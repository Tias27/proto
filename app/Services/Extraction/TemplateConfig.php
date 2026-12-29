<?php

namespace App\Services\Extraction;

/**
 * Skema konfigurasi profil template segmentasi (FR-EXT-07, T-03).
 * Profil awal dibuat dari format laporan DUMMY yang diberikan pengguna, bukan dari standar perusahaan.
 * Admin dapat membuat versi baru setelah laporan contoh asli tersedia (Q-01).
 */
class TemplateConfig
{
    public const SCHEMA = 1;

    /** Field yang dikenali aplikasi. Kunci dipakai oleh validasi tahap berikutnya. */
    public const FIELD_KEYS = ['title', 'description', 'cvss', 'affected_resources', 'standards', 'recommendation', 'evidence', 'risk'];

    public const SUBFIELD_KEYS = ['asset_type', 'base_url', 'endpoint'];

    /** @return array<string, mixed> */
    public static function dummyDefault(): array
    {
        return [
            'schema' => self::SCHEMA,
            'description' => 'Profil DUMMY sesuai format finding dari pengguna: Nama Finding, Deskripsi, CVSS Score, Sumber Daya Terpengaruh (Base URL dan Endpoint untuk web/API), Standar (OWASP dan CWE), Rekomendasi, Bukti Temuan, Risiko.',
            // Bab yang berisi finding. Bila tidak ditemukan, seluruh dokumen dipindai dengan peringatan.
            'findings_chapter_patterns' => ['^(\d+(\.\d+)*\.?\s*)?(hasil\s+temuan|daftar\s+temuan|detail\s+temuan|temuan|findings?|vulnerabilit(y|ies))\b'],
            // Bab setelah daftar finding yang menutup pemindaian.
            'end_patterns' => ['^(\d+(\.\d+)*\.?\s*)?(kesimpulan|penutup|lampiran|rekomendasi\s+umum|conclusion|appendix)\b'],
            // Pembuka finding: heading tingkat teratas di dalam bab temuan, baris yang cocok pola ini, atau label judul.
            'finding_start' => [
                'heading' => true,
                'patterns' => ['^\d+\.\d+\.?\s+\S', '^(finding|temuan)\s*#?\s*\d+\b'],
                'title_label' => true,
            ],
            // Awalan penomoran yang dibuang dari judul finding.
            'title_strip' => '^((\d+\.)*\d+\.?|(finding|temuan)\s*#?\s*\d+\s*[:.\-–]?)\s*',
            'fields' => [
                ['key' => 'title', 'labels' => ['Nama Finding', 'Nama Temuan', 'Judul Finding', 'Judul Temuan', 'Finding Name'], 'required' => true],
                ['key' => 'description', 'labels' => ['Deskripsi', 'Deskripsi Temuan', 'Description'], 'required' => true],
                ['key' => 'cvss', 'labels' => ['CVSS Score', 'Skor CVSS', 'Nilai CVSS', 'CVSS'], 'required' => true],
                ['key' => 'affected_resources', 'labels' => ['Sumber Daya Terpengaruh', 'Sumber Daya Terdampak', 'Aset Terdampak', 'Affected Resources'], 'required' => true],
                ['key' => 'standards', 'labels' => ['Standar', 'Standard', 'Referensi Standar'], 'required' => true],
                ['key' => 'recommendation', 'labels' => ['Rekomendasi', 'Recommendation', 'Saran Perbaikan'], 'required' => true],
                ['key' => 'evidence', 'labels' => ['Bukti Temuan', 'Bukti', 'Evidence', 'Proof of Concept'], 'required' => true],
                ['key' => 'risk', 'labels' => ['Risiko', 'Risk', 'Dampak'], 'required' => true],
            ],
            // Sub-label di dalam Sumber Daya Terpengaruh.
            'subfields' => [
                ['key' => 'asset_type', 'labels' => ['Jenis Aset', 'Tipe Aset', 'Asset Type']],
                ['key' => 'base_url', 'labels' => ['Base URL']],
                ['key' => 'endpoint', 'labels' => ['Endpoint']],
            ],
        ];
    }

    /**
     * Validasi konfigurasi dari Admin. Mengembalikan daftar pesan kesalahan (kosong bila valid).
     *
     * @return list<string>
     */
    public static function validate(mixed $config): array
    {
        if (! is_array($config)) {
            return ['Konfigurasi harus berupa objek JSON.'];
        }
        $errors = [];
        if (($config['schema'] ?? null) !== self::SCHEMA) {
            $errors[] = 'Nilai "schema" harus '.self::SCHEMA.'.';
        }
        foreach (['findings_chapter_patterns', 'end_patterns'] as $key) {
            if (! is_array($config[$key] ?? null)) {
                $errors[] = "\"{$key}\" harus berupa daftar pola.";

                continue;
            }
            foreach ($config[$key] as $i => $pattern) {
                if (! self::validRegex($pattern)) {
                    $errors[] = "Pola \"{$key}\" ke-".($i + 1).' tidak valid.';
                }
            }
        }
        $start = $config['finding_start'] ?? null;
        if (! is_array($start)) {
            $errors[] = '"finding_start" wajib diisi.';
        } else {
            foreach ((array) ($start['patterns'] ?? []) as $i => $pattern) {
                if (! self::validRegex($pattern)) {
                    $errors[] = 'Pola "finding_start.patterns" ke-'.($i + 1).' tidak valid.';
                }
            }
            if (empty($start['heading']) && empty($start['patterns']) && empty($start['title_label'])) {
                $errors[] = 'Minimal satu cara pembuka finding harus aktif (heading, patterns, atau title_label).';
            }
        }
        if (isset($config['title_strip']) && ! self::validRegex($config['title_strip'])) {
            $errors[] = 'Pola "title_strip" tidak valid.';
        }

        $keys = [];
        foreach ((array) ($config['fields'] ?? []) as $i => $field) {
            $n = $i + 1;
            if (! in_array($field['key'] ?? null, self::FIELD_KEYS, true)) {
                $errors[] = "Field ke-{$n}: key harus salah satu dari ".implode(', ', self::FIELD_KEYS).'.';
            }
            if (! is_array($field['labels'] ?? null) || ! array_filter($field['labels'], fn ($l) => is_string($l) && trim($l) !== '')) {
                $errors[] = "Field ke-{$n}: minimal satu label teks.";
            }
            $keys[] = $field['key'] ?? null;
        }
        if (array_diff(['title'], $keys)) {
            $errors[] = 'Field "title" (judul finding) wajib ada.';
        }
        if (count($keys) !== count(array_unique($keys))) {
            $errors[] = 'Setiap key field hanya boleh muncul sekali.';
        }
        foreach ((array) ($config['subfields'] ?? []) as $i => $sub) {
            if (! in_array($sub['key'] ?? null, self::SUBFIELD_KEYS, true) || ! is_array($sub['labels'] ?? null)) {
                $errors[] = 'Subfield ke-'.($i + 1).': key harus salah satu dari '.implode(', ', self::SUBFIELD_KEYS).' dengan daftar label.';
            }
        }

        return $errors;
    }

    private static function validRegex(mixed $pattern): bool
    {
        return is_string($pattern) && $pattern !== '' && strlen($pattern) <= 500
            && @preg_match('~'.str_replace('~', '\~', $pattern).'~iu', '') !== false;
    }

    /** Bentuk regex aman dari pola konfigurasi (tanpa delimiter). */
    public static function regex(string $pattern): string
    {
        return '~'.str_replace('~', '\~', $pattern).'~iu';
    }
}
