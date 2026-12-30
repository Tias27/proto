<?php

namespace App\Services\Validation;

/**
 * PRD 15.1: aturan klasifikasi default, satu baris tabel menjadi satu aturan. Semuanya USULAN (BR-12)
 * sampai standar perusahaan diberikan (T-02). Kondisi memetakan kode sinyal dari pemeriksaan ke aturan.
 *
 * Kondisi: {"signals": [kode...]} dan/atau {"signal_prefix": "FIELD_MISSING:"}.
 * Penanda review manusia (AIV-12) tidak bergantung pada aturan: tetap dipasang walau aturannya dinonaktifkan.
 */
final class DefaultRules
{
    /** @return list<array{code: string, category: string, description: string, condition: array<string, mixed>, default_class: string}> */
    public static function all(): array
    {
        $r = fn (string $code, string $category, string $description, array $condition, string $class) => compact('code', 'category', 'description', 'condition') + ['default_class' => $class];

        return [
            $r('NAME_NOT_DESCRIPTIVE', 'name', 'Nama tidak menggambarkan kerentanan.', ['signals' => ['NAME_MISMATCH']], 'MAJOR'),
            $r('NAME_TOO_GENERIC', 'name', 'Nama terlalu umum, tetapi masih benar.', ['signals' => ['NAME_TOO_GENERIC']], 'MINOR'),
            $r('WRITING_MINOR', 'writing', 'Kesalahan ketik kecil atau format tidak konsisten.', ['signals' => ['WRITING_ISSUE', 'SEVERITY_UNRECOGNIZED', 'STANDARD_FORMAT_INVALID']], 'MINOR'),
            $r('DESC_CONTRADICTS_EVIDENCE', 'description', 'Deskripsi bertentangan dengan bukti.', ['signals' => ['DESC_CONTRADICTS_EVIDENCE']], 'MAJOR'),
            $r('DESC_NEEDS_DETAIL', 'description', 'Penjelasan tambahan masih diperlukan.', ['signals' => ['DESC_NEEDS_DETAIL']], 'MINOR'),
            $r('INFO_MISSING', 'information', 'Informasi penting tidak tersedia. Field wajib kosong (BR-13).',
                ['signals' => ['INFO_MISSING', 'CVSS_SCORE_UNREADABLE'], 'signal_prefix' => 'FIELD_MISSING:'], 'MAJOR'),
            $r('CVSS_VECTOR_INVALID', 'cvss', 'Vector tidak dapat di-parse.', ['signals' => ['CVSS_VECTOR_INVALID']], 'MAJOR'),
            $r('CVSS_SCORE_MISMATCH_MAJOR', 'cvss', 'Vector valid, tetapi skor berbeda substansial dari hasil hitung ulang (selisih >= '.config('validation.cvss_major_diff').').',
                ['signals' => ['CVSS_SCORE_MISMATCH_MAJOR']], 'MAJOR'),
            $r('CVSS_SCORE_MISMATCH_MINOR', 'cvss', 'Selisih skor kecil, atau penulisan versi CVSS tidak konsisten.',
                ['signals' => ['CVSS_SCORE_MISMATCH_MINOR', 'CVSS_VERSION_INCONSISTENT']], 'MINOR'),
            $r('SEVERITY_BAND_MISMATCH', 'severity', 'Severity tidak sesuai band skor (AIV-08).', ['signals' => ['SEVERITY_BAND_MISMATCH']], 'MAJOR'),
            $r('REF_IRRELEVANT', 'references', 'Referensi tidak relevan dengan finding.', ['signals' => ['REF_IRRELEVANT']], 'MAJOR'),
            $r('REF_INCOMPLETE', 'references', 'Referensi kurang lengkap, tetapi relevan.', ['signals' => ['REF_INCOMPLETE', 'OWASP_MISSING', 'CWE_MISSING']], 'MINOR'),
            $r('KB_REF_NOT_FOUND', 'references', 'Tidak ditemukan referensi di KB (penanda review manusia, minimal MINOR).', ['signals' => ['KB_REF_NOT_FOUND']], 'MINOR'),
            $r('EV_MISSING', 'evidence', 'EV-MISSING (bukti diwajibkan oleh standar).', ['signals' => ['EV_MISSING']], 'MAJOR'),
            $r('EV_UNRELATED', 'evidence', 'EV-UNRELATED.', ['signals' => ['EV_UNRELATED']], 'MAJOR'),
            $r('EV_UNREADABLE_WITH_OTHER', 'evidence', 'EV-UNREADABLE, dengan bukti utama lain tersedia.', ['signals' => ['EV_UNREADABLE_WITH_OTHER']], 'MINOR'),
            $r('EV_UNREADABLE_ONLY', 'evidence', 'EV-UNREADABLE, tanpa bukti utama lain.', ['signals' => ['EV_UNREADABLE_ONLY']], 'MAJOR'),
            $r('EV_PARTIAL', 'evidence', 'EV-PARTIAL.', ['signals' => ['EV_PARTIAL']], 'MINOR'),
            $r('EV_UNCERTAIN', 'evidence', 'EV-UNCERTAIN (penanda review manusia).', ['signals' => ['EV_UNCERTAIN']], 'MINOR'),
            $r('ADMIN_MINOR', 'administration', 'Ketidaksesuaian administratif yang tidak mengubah substansi finding.', ['signals' => ['ADMIN_ISSUE']], 'MINOR'),
        ];
    }

    public const CATEGORY_LABELS = [
        'name' => 'Nama', 'writing' => 'Penulisan', 'description' => 'Deskripsi', 'information' => 'Informasi',
        'cvss' => 'CVSS', 'severity' => 'Severity', 'references' => 'Referensi', 'evidence' => 'Bukti', 'administration' => 'Administrasi',
    ];
}
