<?php

namespace App\Services\Validation;

/**
 * PRD 12.4 AIV-09, BR-13: keberadaan field wajib. Daftar field wajib diambil dari profil template yang dipakai
 * saat ekstraksi (`required: true`); profil dummy disusun dari format finding contoh pengguna.
 * Aset web dan API wajib memuat base URL dan endpoint pada Sumber Daya Terpengaruh (format dummy pengguna).
 */
class RequiredFieldsChecker
{
    /** Kunci field template -> kolom finding. */
    private const COLUMNS = [
        'title' => 'title', 'description' => 'description', 'cvss' => 'cvss_score_raw', 'affected_resources' => 'affected_resources',
        'standards' => 'standards', 'recommendation' => 'recommendation', 'evidence' => 'evidence_text', 'risk' => 'risk',
    ];

    public const SUBFIELD_LABELS = ['base_url' => 'Base URL', 'endpoint' => 'Endpoint'];

    /**
     * @param  array<string, mixed>  $finding  kolom finding (judul, deskripsi, dst.)
     * @param  array<string, mixed>  $templateConfig  konfigurasi profil template
     */
    public function check(array $finding, int $imageCount, array $templateConfig): CheckResult
    {
        $missing = [];
        foreach ((array) ($templateConfig['fields'] ?? []) as $field) {
            if (empty($field['required'])) {
                continue;
            }
            $key = (string) $field['key'];
            $value = trim((string) ($finding[self::COLUMNS[$key] ?? $key] ?? ''));
            // Bukti berupa gambar saja tetap dianggap ada; kecukupannya dinilai pada pemeriksaan bukti.
            if ($value === '' && ! ($key === 'evidence' && $imageCount > 0)) {
                $missing[$key] = (string) ($field['labels'][0] ?? $key);
            }
        }

        $assetType = trim((string) ($finding['asset_type'] ?? ''));
        $isWeb = $assetType !== ''
            ? (bool) preg_match(config('validation.web_asset_pattern'), $assetType)
            : (bool) preg_match('~https?://~i', (string) ($finding['affected_resources'] ?? ''));
        if ($isWeb && ! isset($missing['affected_resources'])) {
            foreach (self::SUBFIELD_LABELS as $key => $label) {
                if (trim((string) ($finding[$key] ?? '')) === '') {
                    $missing[$key] = $label;
                }
            }
        }

        $signals = array_map(fn ($k) => 'FIELD_MISSING:'.$k, array_keys($missing));

        return new CheckResult('required_fields', 'deterministic', $missing ? 'tidak_sesuai' : 'sesuai',
            $missing ? 'Field wajib kosong: '.implode(', ', $missing).'.' : 'Semua field wajib terisi.',
            $signals, details: ['missing' => $missing, 'web_asset' => $isWeb]);
    }
}
