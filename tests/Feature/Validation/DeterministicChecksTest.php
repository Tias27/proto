<?php

namespace Tests\Feature\Validation;

use App\Services\Extraction\TemplateConfig;
use App\Services\Validation\CvssChecker;
use App\Services\Validation\CvssVector;
use App\Services\Validation\RequiredFieldsChecker;
use App\Services\Validation\StandardsFormatChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// PRD 12.4 (AIV-06 s.d. AIV-09), FR-VAL-04, BR-13: pemeriksaan oleh kode. Tanpa database.
class DeterministicChecksTest extends TestCase
{
    /** Skor acuan dari kalkulator resmi FIRST. */
    public static function firstVectors(): array
    {
        return [
            ['CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 9.8],
            ['CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:C/C:L/I:L/A:N', 6.1],
            ['CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N', 6.5],
            ['CVSS:3.1/AV:N/AC:H/PR:N/UI:R/S:U/C:L/I:N/A:N', 3.1],
            ['CVSS:3.1/AV:L/AC:L/PR:L/UI:N/S:U/C:H/I:H/A:H', 7.8],
            ['CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:C/C:H/I:H/A:H', 10.0],
            ['CVSS:3.1/AV:P/AC:H/PR:H/UI:R/S:U/C:N/I:N/A:N', 0.0],
            ['CVSS:3.0/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 9.8],
            ['CVSS:4.0/AV:N/AC:L/AT:N/PR:N/UI:N/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N', 9.3],
            ['CVSS:4.0/AV:N/AC:L/AT:N/PR:N/UI:N/VC:L/VI:N/VA:N/SC:N/SI:N/SA:N', 6.9],
            ['CVSS:4.0/AV:L/AC:L/AT:N/PR:L/UI:N/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N', 8.5],
            // Urutan metrik tidak baku tetap dihitung dengan benar.
            ['CVSS:3.1/C:H/I:H/A:H/AV:N/AC:L/PR:N/UI:N/S:U', 9.8],
        ];
    }

    #[DataProvider('firstVectors')]
    public function test_vector_scores_match_first_calculator(string $vector, float $expected): void
    {
        [$v, $error] = CvssVector::parse($vector);
        $this->assertNull($error);
        $this->assertSame($expected, $v->baseScore());
    }

    public static function invalidVectors(): array
    {
        return [
            'tanpa prefix' => ['AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 'Prefix'],
            'versi tidak dikenal' => ['CVSS:2.0/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 'Prefix'],
            'metrik kurang' => ['CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H', 'tidak lengkap: A'],
            'sisa teks' => ['CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H/xyz', 'bukan metrik'],
            'nilai salah' => ['CVSS:3.1/AV:X/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 'AV:X tidak valid'],
            'duplikat' => ['CVSS:3.1/AV:N/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 'lebih dari sekali'],
            'metrik 4.0 di 3.1' => ['CVSS:3.1/AV:N/AC:L/AT:N/PR:N/UI:N/S:U/C:H/I:H/A:H', 'tidak dikenal'],
        ];
    }

    #[DataProvider('invalidVectors')]
    public function test_invalid_vectors_are_rejected_with_reason(string $vector, string $reason): void
    {
        [$v, $error] = CvssVector::parse($vector);
        $this->assertNull($v);
        $this->assertStringContainsString($reason, $error);
    }

    private function cvss(array $f): array
    {
        $r = (new CvssChecker)->check($f);

        return [$r->status, $r->signals, $r];
    }

    public function test_consistent_cvss_passes(): void
    {
        [$status, $signals, $r] = $this->cvss(['cvss_score' => '9.8', 'severity' => 'Critical', 'cvss_vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 'cvss_score_raw' => 'Skor: 9.8 (Critical)']);

        $this->assertSame(['sesuai', []], [$status, $signals]);
        $this->assertSame(9.8, $r->details['computed_score']);
        $this->assertSame('cvss_deterministic', $r->category);
        $this->assertSame('deterministic', $r->source);
    }

    public function test_score_mismatch_thresholds(): void
    {
        $vector = 'CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N'; // 6.5
        [, $major, $r] = $this->cvss(['cvss_score' => '9.8', 'severity' => 'Critical', 'cvss_vector' => $vector]);
        $this->assertSame(['CVSS_SCORE_MISMATCH_MAJOR'], $major);
        $this->assertSame(3.3, $r->details['score_diff']);
        $this->assertSame(9.8, $r->details['reported_score'], 'skor laporan tidak diubah (BR-06)');

        [, $minor] = $this->cvss(['cvss_score' => '6.0', 'severity' => 'Medium', 'cvss_vector' => $vector]);
        $this->assertSame(['CVSS_SCORE_MISMATCH_MINOR'], $minor);

        config(['validation.cvss_major_diff' => 0.4]);
        [, $strict] = $this->cvss(['cvss_score' => '6.0', 'severity' => 'Medium', 'cvss_vector' => $vector]);
        $this->assertSame(['CVSS_SCORE_MISMATCH_MAJOR'], $strict, 'ambang dari config');
    }

    public function test_severity_band_and_unrecognized_severity(): void
    {
        [, $band, $r] = $this->cvss(['cvss_score' => '5.4', 'severity' => 'High', 'cvss_vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:U/C:L/I:L/A:N']);
        $this->assertSame(['SEVERITY_BAND_MISMATCH'], $band);
        $this->assertStringContainsString('High tidak sesuai band skor 5.4 (Medium)', $r->reason);

        [, $alias] = $this->cvss(['cvss_score' => '7.5', 'severity' => 'Tinggi']);
        $this->assertSame([], $alias, 'severity bahasa Indonesia dikenali');

        [, $unknown] = $this->cvss(['cvss_score' => '7.5', 'severity' => 'Gawat']);
        $this->assertSame(['SEVERITY_UNRECOGNIZED'], $unknown);

        [, $edges] = $this->cvss(['cvss_score' => '0.0', 'severity' => 'Informational']);
        $this->assertSame([], $edges);
    }

    public function test_missing_vector_skips_vector_check_only(): void
    {
        [$status, $signals, $r] = $this->cvss(['cvss_score' => '7.5', 'severity' => 'High', 'cvss_score_raw' => '7.5 (High)']);

        $this->assertSame(['sesuai', []], [$status, $signals]);
        $this->assertFalse($r->details['vector_checked']);
        $this->assertStringContainsString('pemeriksaan vector dilewati', $r->reason);

        [, $band] = $this->cvss(['cvss_score' => '7.5', 'severity' => 'Low']);
        $this->assertSame(['SEVERITY_BAND_MISMATCH'], $band, 'band tetap diperiksa tanpa vector');
    }

    public function test_invalid_vector_unreadable_score_and_version_text(): void
    {
        [, $invalid] = $this->cvss(['cvss_score' => '9.8', 'severity' => 'Critical', 'cvss_vector' => 'CVSS:3.1/AV:N/AC:L']);
        $this->assertSame(['CVSS_VECTOR_INVALID'], $invalid);

        [$status, $unreadable] = $this->cvss(['cvss_score' => null, 'cvss_score_raw' => 'Skor: tinggi sekali']);
        $this->assertSame(['tidak_sesuai', ['CVSS_SCORE_UNREADABLE']], [$status, $unreadable]);

        [$empty] = $this->cvss(['cvss_score' => null, 'cvss_score_raw' => null]);
        $this->assertSame('tidak_dapat_ditentukan', $empty, 'field kosong ditangani pemeriksaan field wajib');

        [, $version] = $this->cvss(['cvss_score' => '9.8', 'severity' => 'Critical', 'cvss_score_raw' => 'CVSS v3.0 9.8',
            'cvss_vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H']);
        $this->assertSame(['CVSS_VERSION_INCONSISTENT'], $version);

        [, $sameMajor] = $this->cvss(['cvss_score' => '9.8', 'severity' => 'Critical', 'cvss_score_raw' => 'CVSS v3 9.8',
            'cvss_vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H']);
        $this->assertSame([], $sameMajor);
    }

    public function test_required_fields_and_web_subfields(): void
    {
        $config = TemplateConfig::dummyDefault();
        $full = [
            'title' => 'SQLi', 'description' => 'd', 'cvss_score_raw' => '9.8', 'affected_resources' => 'Base URL: https://a.test Endpoint: GET /x',
            'standards' => 'A03:2021, CWE-89', 'recommendation' => 'r', 'evidence_text' => 'e', 'risk' => 'k',
            'asset_type' => 'Web Application', 'base_url' => 'https://a.test', 'endpoint' => 'GET /x',
        ];
        $checker = new RequiredFieldsChecker;

        $this->assertSame([], $checker->check($full, 0, $config)->signals);
        $this->assertSame(['FIELD_MISSING:risk'], $checker->check(['risk' => ''] + $full, 0, $config)->signals);
        $this->assertSame(['FIELD_MISSING:endpoint'], $checker->check(['endpoint' => null] + $full, 0, $config)->signals);
        $this->assertSame([], $checker->check(['evidence_text' => null] + $full, 2, $config)->signals, 'bukti berupa gambar saja tetap ada');
        $this->assertSame(['FIELD_MISSING:evidence'], $checker->check(['evidence_text' => null] + $full, 0, $config)->signals);
        $this->assertSame([], $checker->check(['asset_type' => 'Mobile Android', 'endpoint' => null, 'base_url' => null] + $full, 0, $config)->signals,
            'base URL dan endpoint hanya wajib untuk web dan API');
        $this->assertSame(['FIELD_MISSING:base_url'], $checker->check(['asset_type' => 'API', 'base_url' => ''] + $full, 0, $config)->signals);
        $this->assertSame(['FIELD_MISSING:affected_resources'], $checker->check(['affected_resources' => '', 'endpoint' => null] + $full, 0, $config)->signals,
            'sub-field tidak dilaporkan dua kali bila sumber daya kosong');
    }

    public function test_standards_format(): void
    {
        $c = new StandardsFormatChecker;

        $ok = $c->check("OWASP Top 10 2021: A03:2021 - Injection\nCWE-89: SQL Injection");
        $this->assertSame([], $ok->signals);
        $this->assertSame(['CWE-89'], $ok->details['cwe_ids']);
        $this->assertSame([], $c->check('OWASP API Security Top 10 2023: API4:2023, CWE-770')->signals);
        $this->assertSame(['STANDARD_FORMAT_INVALID', 'OWASP_MISSING', 'CWE_MISSING'], $c->check('OWASP A7')->signals);
        $this->assertSame(['CWE_MISSING'], $c->check('A01:2021 Broken Access Control')->signals);
        $this->assertSame(['STANDARD_FORMAT_INVALID', 'CWE_MISSING'], $c->check('A01:2021, CWE 639')->signals);
        $this->assertSame('tidak_dapat_ditentukan', $c->check(null)->status);
    }
}
