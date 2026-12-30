<?php

namespace App\Services\Validation;

use App\Services\Extraction\TemplateConfig;

/**
 * AIV-15: catatan perbaikan dibentuk dari template dan hasil terstruktur (sinyal + nilai hasil pemeriksaan),
 * bukan teks bebas AI, sehingga hanya menyebut kondisi yang memang terdeteksi pada laporan.
 */
final class FixNotes
{
    private const TEMPLATES = [
        'CVSS_VECTOR_INVALID' => 'Perbaiki vector CVSS: :vector_error',
        'CVSS_SCORE_MISMATCH_MAJOR' => 'Sesuaikan skor CVSS dengan vector: skor tertulis :reported_score, hasil hitung ulang :computed_score.',
        'CVSS_SCORE_MISMATCH_MINOR' => 'Periksa skor CVSS: skor tertulis :reported_score, hasil hitung ulang :computed_score.',
        'CVSS_VERSION_INCONSISTENT' => 'Samakan penulisan versi CVSS dengan prefix vector (CVSS :version).',
        'CVSS_SCORE_UNREADABLE' => 'Tulis skor CVSS sebagai angka 0.0 sampai 10.0.',
        'SEVERITY_BAND_MISMATCH' => 'Sesuaikan severity dengan band skor :reported_score (:band_severity).',
        'SEVERITY_UNRECOGNIZED' => 'Gunakan salah satu severity: None, Low, Medium, High, atau Critical.',
        'STANDARD_FORMAT_INVALID' => 'Tulis standar dengan format lengkap: kategori OWASP dengan kode dan tahun, serta ID CWE dengan format CWE-nomor.',
        'OWASP_MISSING' => 'Cantumkan kategori OWASP yang relevan beserta kode dan tahunnya.',
        'CWE_MISSING' => 'Cantumkan ID CWE yang relevan (format CWE-nomor).',
        'NAME_MISMATCH' => 'Ganti nama finding agar menggambarkan kerentanan yang dijelaskan.',
        'NAME_TOO_GENERIC' => 'Perjelas nama finding agar lebih spesifik.',
        'DESC_CONTRADICTS_EVIDENCE' => 'Selaraskan deskripsi dengan bukti yang dilampirkan.',
        'DESC_NEEDS_DETAIL' => 'Tambahkan penjelasan pada deskripsi.',
        'INFO_MISSING' => 'Lengkapi informasi penting yang belum tersedia pada finding.',
        'REF_IRRELEVANT' => 'Ganti standar atau referensi dengan yang relevan dengan kerentanan.',
        'REF_INCOMPLETE' => 'Lengkapi standar atau referensi.',
        'EV_MISSING' => 'Lampirkan bukti temuan beserta penjelasannya.',
        'EV_UNRELATED' => 'Ganti bukti dengan bukti yang berkaitan dengan finding.',
        'EV_UNREADABLE_WITH_OTHER' => 'Ganti gambar bukti yang tidak terbaca dengan versi yang jelas.',
        'EV_UNREADABLE_ONLY' => 'Ganti gambar bukti yang tidak terbaca dengan versi yang jelas dan tambahkan penjelasan bukti.',
        'EV_PARTIAL' => 'Lengkapi bukti agar menjelaskan seluruh kondisi yang dilaporkan.',
        'WRITING_ISSUE' => 'Perbaiki kesalahan penulisan atau format yang tidak konsisten.',
        'ADMIN_ISSUE' => 'Perbaiki ketidaksesuaian administratif pada finding.',
    ];

    private const SUBFIELD_LABELS = ['base_url' => 'Base URL', 'endpoint' => 'Endpoint', 'asset_type' => 'Jenis Aset'];

    /**
     * @param  list<string>  $signals
     * @param  array<string, mixed>  $values  nilai hasil pemeriksaan deterministik (details)
     * @return list<string>
     */
    public static function build(array $signals, array $values, array $templateConfig): array
    {
        $labels = self::SUBFIELD_LABELS;
        foreach ((array) ($templateConfig['fields'] ?? TemplateConfig::dummyDefault()['fields']) as $field) {
            $labels[$field['key']] = $field['labels'][0] ?? $field['key'];
        }

        $notes = [];
        foreach (array_unique($signals) as $signal) {
            if (str_starts_with($signal, 'FIELD_MISSING:')) {
                $key = substr($signal, strlen('FIELD_MISSING:'));
                $notes[] = 'Lengkapi bagian '.($labels[$key] ?? $key).'.';

                continue;
            }
            $template = self::TEMPLATES[$signal] ?? null;
            if ($template === null) {
                continue;
            }
            $note = preg_replace_callback('~:([a-z_]+)~', fn ($m) => isset($values[$m[1]]) && is_scalar($values[$m[1]]) ? (string) $values[$m[1]] : $m[0], $template);
            // Template yang nilainya tidak tersedia tidak dipakai, agar catatan tidak menyebut kondisi yang tidak ada (AIV-15).
            if (! preg_match('~:[a-z_]+~', $note)) {
                $notes[] = $note;
            }
        }

        return array_values(array_unique($notes));
    }
}
