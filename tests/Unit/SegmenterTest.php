<?php

namespace Tests\Unit;

use App\Services\Extraction\Segmenter;
use App\Services\Extraction\TemplateConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// FR-EXT-07: segmentasi finding dari blok dokumen berdasarkan profil template.
class SegmenterTest extends TestCase
{
    /** @return array<string, array{string, ?string, ?string, ?string}> */
    public static function cvssTexts(): array
    {
        return [
            'skor dan vector' => ['9.8 (Critical) CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', '9.8', 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 'Critical'],
            'koma desimal dan bahasa Indonesia' => ['Skor 6,5 - Sedang', '6.5', null, 'Medium'],
            'versi CVSS tidak dibaca sebagai skor' => ['CVSS v3.1 skor 5.3 Medium', '5.3', null, 'Medium'],
            'vector tanpa prefiks' => ['AV:N/AC:H/PR:N/UI:R/S:U/C:L/I:N/A:N', null, 'AV:N/AC:H/PR:N/UI:R/S:U/C:L/I:N/A:N', null],
            'skor 10' => ['Score: 10.0 Kritis', '10.0', null, 'Critical'],
            'tanpa skor' => ['Belum dinilai', null, null, null],
        ];
    }

    #[DataProvider('cvssTexts')]
    public function test_parse_cvss(string $text, ?string $score, ?string $vector, ?string $severity): void
    {
        $this->assertSame(['score' => $score, 'vector' => $vector, 'severity' => $severity], Segmenter::parseCvss($text));
    }

    private function blocks(array $items): array
    {
        $out = [];
        foreach ($items as $i => [$type, $value]) {
            $b = ['type' => $type, 'order' => $i + 1, 'page' => null, 'id' => $type === 'image' ? $value : 'b'.($i + 1)];
            match ($type) {
                'heading' => $b += ['text' => $value[0], 'level' => $value[1]],
                'paragraph' => $b += ['text' => $value, 'source' => 'text', 'soft_wrap' => false],
                'image' => $b += ['mime' => 'image/png', 'width' => 10, 'height' => 10],
                default => null,
            };
            $out[] = $b;
        }

        return $out;
    }

    public function test_heading_layout_is_split_into_findings_with_fields(): void
    {
        $result = (new Segmenter(TemplateConfig::dummyDefault()))->segment($this->blocks([
            ['heading', ['Ringkasan', 1]],
            ['paragraph', 'Teks pengantar yang bukan finding.'],
            ['heading', ['Hasil Temuan', 1]],
            ['heading', ['3.1 SQL Injection pada Login', 2]],
            ['paragraph', 'Deskripsi: Parameter username tidak divalidasi.'],
            ['paragraph', 'CVSS Score: 9.8 Critical CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H'],
            ['paragraph', 'Sumber Daya Terpengaruh:'],
            ['paragraph', 'Base URL: https://portal.dummy.test'],
            ['paragraph', 'Endpoint: POST /auth/login'],
            ['paragraph', 'Standar: OWASP A03:2021, CWE-89'],
            ['paragraph', 'Rekomendasi: Gunakan prepared statement.'],
            ['paragraph', 'Bukti Temuan:'],
            ['image', 'img1'],
            ['paragraph', 'Risiko: Data pengguna dapat dibaca.'],
            ['heading', ['3.2 Header Keamanan Tidak Ada', 2]],
            ['paragraph', 'Deskripsi: Header CSP tidak dikirim.'],
            ['image', 'img2'],
            ['heading', ['Lampiran', 1]],
            ['image', 'img3'],
        ]));

        $this->assertCount(2, $result['findings']);
        [$first, $second] = $result['findings'];
        $this->assertSame('SQL Injection pada Login', $first['title']);
        $this->assertSame([], $first['warnings']);
        $this->assertTrue($first['template_match']);
        $this->assertSame('9.8', $first['cvss_score']);
        $this->assertSame('Critical', $first['severity']);
        $this->assertSame('https://portal.dummy.test', $first['base_url']);
        $this->assertSame('POST /auth/login', $first['endpoint']);
        $this->assertSame(['img1'], $first['image_ids']);

        $this->assertFalse($second['template_match']);
        $this->assertSame(1, $result['unmatched']);
        $this->assertNotEmpty(array_filter($result['warnings'], fn ($w) => $w['code'] === 'FR-EXT-07' && str_contains($w['message'], 'Finding 2')));

        // Keterkaitan gambar: di bawah label bukti tinggi, field lain sedang, di luar bab temuan tidak terhubung.
        $this->assertSame(['finding' => 'f1', 'field' => 'evidence', 'confidence' => 'high'], array_intersect_key($result['image_links']['img1'], array_flip(['finding', 'field', 'confidence'])));
        $this->assertSame('f2', $result['image_links']['img2']['finding']);
        $this->assertNotSame('high', $result['image_links']['img2']['confidence']);
        $this->assertNull($result['image_links']['img3']['finding']);
    }

    public function test_template_config_validation(): void
    {
        $this->assertSame([], TemplateConfig::validate(TemplateConfig::dummyDefault()));
        $this->assertSame(['Konfigurasi harus berupa objek JSON.'], TemplateConfig::validate('teks'));

        $bad = TemplateConfig::dummyDefault();
        $bad['schema'] = 2;
        $bad['end_patterns'] = ['[tidak ditutup'];
        $bad['fields'][] = ['key' => 'title', 'labels' => ['Judul']];
        $bad['fields'][] = ['key' => 'tidak_dikenal', 'labels' => []];
        $errors = TemplateConfig::validate($bad);
        $this->assertContains('Nilai "schema" harus 1.', $errors);
        $this->assertContains('Pola "end_patterns" ke-1 tidak valid.', $errors);
        $this->assertContains('Setiap key field hanya boleh muncul sekali.', $errors);
        $this->assertNotEmpty(array_filter($errors, fn ($e) => str_contains($e, 'minimal satu label')));
    }
}
