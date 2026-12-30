<?php

namespace Tests\Feature\Validation;

use App\Services\Extraction\TemplateConfig;
use App\Services\Kb\KbRetrieval;
use App\Services\Validation\AiOutputInvalid;
use App\Services\Validation\AiOutputValidator;
use App\Services\Validation\CheckResult;
use App\Services\Validation\EvidencePresenceChecker;
use App\Services\Validation\FindingAssessor;
use App\Services\Validation\PromptBuilder;
use Tests\TestCase;

// PRD 12.3, 12.5, BR-04, BR-11, AIV-11, AIV-14, DESIGN 7.4, 7.5. Tanpa database.
class AssessmentRulesTest extends TestCase
{
    private function san(array $overrides = []): array
    {
        return $overrides + [
            'id' => 1, 'ref' => 'f1', 'ordinal' => 1, 'title' => 'SQL Injection', 'description' => 'Parameter id rentan.',
            'cvss_score_raw' => '9.8', 'cvss_vector' => null, 'severity' => 'Critical', 'asset_type' => 'API', 'base_url' => 'https://[[HOST_01]]',
            'endpoint' => 'GET /x', 'affected_resources' => 'GET /x', 'standards' => 'A03:2021, CWE-89', 'recommendation' => 'r',
            'evidence_text' => 'Respons memuat seluruh data.', 'risk' => 'k', 'images' => [], 'images_unverified' => 0,
        ];
    }

    private function image(int $id, array $o = []): array
    {
        return $o + ['id' => $id, 'ref' => "img{$id}", 'field' => 'evidence', 'sanitized_key' => "s/{$id}.png", 'ocr_text' => 'HTTP/1.1 200 OK', 'ocr_confidence' => 90.0, 'link_confidence' => 'high'];
    }

    private function ai(string $evidence = 'EV-SUPPORTS', array $checks = [], array $top = []): array
    {
        $c = fn ($s = 'sesuai') => ['status' => $s, 'reason' => 'ok', 'quotes' => [], 'kb_refs' => ['KB-REF-1'], 'issues' => []];

        return $top + ['finding_ref' => 'f1', 'checks' => array_replace_recursive(['name' => $c(), 'description' => $c(), 'severity_cvss' => $c(), 'references' => $c(), 'evidence' => $c($evidence)], $checks),
            'fix_suggestions' => [], 'needs_human_review' => false, 'confidence' => null, 'warnings' => [], 'invalid_refs' => []];
    }

    private function assess(array $san, array $ai, bool $vision = false, ?CheckResult $presence = null, array $promptMeta = []): array
    {
        $det = [
            'cvss' => new CheckResult('cvss_deterministic', 'deterministic', 'sesuai', 'ok'),
            'required' => new CheckResult('required_fields', 'deterministic', 'sesuai', 'ok'),
            'standards' => new CheckResult('standards_format', 'deterministic', 'sesuai', 'ok'),
            'evidence' => $presence,
        ];
        $retrieval = new KbRetrieval('fulltext', [['ref' => 'KB-REF-1', 'chunk_id' => 1]]);
        $prompt = $promptMeta + ['sent_refs' => ['KB-REF-1'], 'dropped_refs' => [], 'truncated' => [], 'quote_source' => $san['description'].' '.$san['evidence_text'],
            'images_sent' => $vision ? array_column($san['images'], 'id') : []];
        $count = count($san['images']) + $san['images_unverified'];

        return (new FindingAssessor)->assess($san, $count, $det, $retrieval, $ai, $prompt, $vision, TemplateConfig::dummyDefault());
    }

    private function evidence(array $result): CheckResult
    {
        return collect($result['checks'])->firstWhere('category', 'evidence');
    }

    public function test_text_evidence_supported_without_images_needs_no_review(): void
    {
        $r = $this->assess($this->san(), $this->ai());

        $this->assertSame(['EV-SUPPORTS', [], false], [$this->evidence($r)->status, $r['signals'], $r['needs_human_review']]);
    }

    public function test_visual_reference_rules_for_normal_and_scanned_documents(): void
    {
        $c = new EvidencePresenceChecker;
        $this->assertSame('EV-MISSING', $c->check('Lihat lampiran.', 0)?->status, 'AC-10');
        $this->assertSame('EV-MISSING', $c->check('', 0)?->status);
        $this->assertNull($c->check('Lihat screenshot.', 1));
        $this->assertNull($c->check("POST /login\nGambar 1. Bukti", 0, fromScan: true), 'scan: screenshot sudah menjadi teks OCR');

        $r = $this->assess($this->san(['from_scan' => true]), $this->ai());
        $this->assertContains('Bukti berasal dari halaman hasil scan dan hanya dinilai dari teks OCR.', $r['review_reasons']);
    }

    public function test_ocr_only_supported_image_evidence_is_flagged(): void
    {
        $r = $this->assess($this->san(['images' => [$this->image(1)]]), $this->ai());

        $this->assertTrue($r['needs_human_review'], 'PRD 12.3 / Q-04');
        $this->assertContains('Bukti gambar dinilai lewat teks OCR saja (vision tidak aktif).', $r['review_reasons']);

        $vision = $this->assess($this->san(['images' => [$this->image(1)]]), $this->ai(), true);
        $this->assertFalse($vision['needs_human_review']);
    }

    public function test_image_without_explanation_is_not_proof(): void
    {
        $r = $this->assess($this->san(['evidence_text' => '', 'images' => [$this->image(1)]]), $this->ai(), true);

        $ev = $this->evidence($r);
        $this->assertSame(['EV-PARTIAL', 'EV-SUPPORTS'], [$ev->status, $ev->details['ai_status']], 'BR-11');
        $this->assertSame(['EV_PARTIAL'], $r['signals']);
        $this->assertTrue($r['needs_human_review']);
    }

    public function test_evidence_status_mapping(): void
    {
        $this->assertSame(['EV_UNREADABLE_WITH_OTHER'], $this->assess($this->san(['images' => [$this->image(1)]]), $this->ai('EV-UNREADABLE'), true)['signals']);
        $this->assertSame(['EV_UNREADABLE_ONLY'], $this->assess($this->san(['evidence_text' => '', 'images' => [$this->image(1)]]), $this->ai('EV-UNREADABLE'), true)['signals']);
        $this->assertSame(['EV_UNRELATED'], $this->assess($this->san(), $this->ai('EV-UNRELATED'))['signals']);
        $uncertain = $this->assess($this->san(), $this->ai('EV-UNCERTAIN'));
        $this->assertSame([['EV_UNCERTAIN'], true], [$uncertain['signals'], $uncertain['needs_human_review']]);
    }

    public function test_unverified_and_weakly_linked_images_are_flagged_even_if_ai_is_sure(): void
    {
        $r = $this->assess($this->san(['images_unverified' => 2, 'images' => [$this->image(1, ['link_confidence' => 'low'])]]), $this->ai(), true);

        $this->assertContains('2 gambar bukti tidak dapat diperiksa sensor dan tidak dikirim ke AI.', $r['review_reasons']);
        $this->assertContains('Keterkaitan gambar img1 dengan finding rendah.', $r['review_reasons']);
    }

    public function test_inconsistent_or_undetermined_ai_output_is_flagged(): void
    {
        $noCode = $this->assess($this->san(), $this->ai(checks: ['name' => ['status' => 'tidak_sesuai']]));
        $this->assertContains('Hasil AI tidak konsisten: kategori nama tidak sesuai tanpa kode temuan.', $noCode['review_reasons']);

        $undetermined = $this->assess($this->san(), $this->ai(checks: ['references' => ['status' => 'tidak_dapat_ditentukan']]));
        $this->assertContains('AI tidak dapat menentukan kategori standar dan referensi.', $undetermined['review_reasons']);

        $truncated = $this->assess($this->san(), $this->ai(), promptMeta: ['truncated' => ['description']]);
        $this->assertContains('Teks finding terlalu panjang dan dipotong sebelum dikirim ke AI.', $truncated['review_reasons']);
    }

    public function test_quotes_must_exist_in_the_report(): void
    {
        $r = $this->assess($this->san(), $this->ai(checks: ['description' => ['quotes' => ['parameter  ID rentan', 'kalimat karangan AI']]]));

        $desc = collect($r['checks'])->firstWhere('category', 'description');
        $this->assertSame(['parameter  ID rentan'], $desc->quotes);
        $this->assertTrue($r['needs_human_review']);
        [$kept] = FindingAssessor::verifyQuotes(['Parameter id … data.'], FindingAssessor::normalize('Parameter id rentan. Respons memuat seluruh data.'));
        $this->assertCount(1, $kept, 'kutipan dengan elipsis dicocokkan per potongan');
    }

    public function test_validator_accepts_fenced_json_drops_unknown_fields_and_rejects_bad_status(): void
    {
        $v = new AiOutputValidator;
        $base = $this->ai();
        unset($base['warnings'], $base['invalid_refs']);
        $base['checks']['name']['issues'] = ['name_too_generic', 'BUKAN_KODE'];
        $base['checks']['name']['catatan'] = 'x';
        $base['confidence'] = 7;

        $out = $v->validate("Hasil:\n```json\n".json_encode($base)."\n```", 'f1', ['KB-REF-1']);
        $this->assertSame(['NAME_TOO_GENERIC'], $out['checks']['name']['issues']);
        $this->assertNull($out['confidence']);
        $this->assertSame(['Field tidak dikenal dibuang: checks.name.catatan', 'Kode temuan tidak dikenal dibuang pada name: BUKAN_KODE', 'confidence di luar rentang 0-1 dibuang'], $out['warnings']);

        foreach ([
            fn ($d) => $d + ['finding_ref' => 'f2'],
            fn ($d) => array_replace_recursive($d, ['checks' => ['evidence' => ['status' => 'sesuai']]]),
            fn ($d) => array_replace_recursive($d, ['checks' => ['name' => ['quotes' => [1]]]]),
            fn ($d) => array_replace($d, ['needs_human_review' => 'ya']),
        ] as $i => $mutate) {
            $bad = $mutate($i === 0 ? array_diff_key($base, ['finding_ref' => 1]) : $base);
            try {
                $v->validate(json_encode($bad), 'f1', ['KB-REF-1']);
                $this->fail("kasus {$i} seharusnya ditolak");
            } catch (AiOutputInvalid) {
                $this->addToAssertionCount(1);
            }
        }
        $missing = $base;
        unset($missing['checks']['evidence']);
        $this->expectException(AiOutputInvalid::class);
        $v->validate(json_encode($missing), 'f1', []);
    }

    public function test_prompt_is_trimmed_from_lowest_ranked_reference_then_truncated(): void
    {
        $refs = array_map(fn ($n) => ['ref' => "KB-REF-{$n}", 'document_title' => 'Dok', 'version_no' => 1, 'heading_path' => null, 'page' => null,
            'body' => str_repeat("isi referensi {$n} ", 300)], [1, 2, 3]);
        $builder = new PromptBuilder;
        $det = ['CVSS' => 'ok'];

        $full = $builder->build($this->san(), new KbRetrieval('fulltext', $refs), $det, false, null);
        $this->assertSame(['KB-REF-1', 'KB-REF-2', 'KB-REF-3'], $full['sent_refs']);
        $this->assertSame([], $full['truncated']);

        $limit = $full['estimated_tokens'] + (int) config('validation.ai_output_tokens') - 1500;
        $trimmed = $builder->build($this->san(), new KbRetrieval('fulltext', $refs), $det, false, $limit);
        $this->assertSame(['KB-REF-1'], $trimmed['sent_refs'], 'DESIGN 7.5: peringkat terbawah dipangkas dulu');
        $this->assertSame(['KB-REF-2', 'KB-REF-3'], $trimmed['dropped_refs']);

        $long = $this->san(['description' => str_repeat('panjang ', 4000)]);
        $cut = $builder->build($long, new KbRetrieval('fulltext', $refs), $det, false, 6000);
        $this->assertSame([], $cut['sent_refs']);
        $this->assertContains('description', $cut['truncated']);
        $this->assertStringContainsString('[dipotong oleh sistem]', $cut['messages'][1]['content']);
        $this->assertLessThanOrEqual(6000 - (int) config('validation.ai_output_tokens'), $cut['estimated_tokens']);
    }
}
