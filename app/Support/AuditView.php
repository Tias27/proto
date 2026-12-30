<?php

namespace App\Support;

use App\Models\AuditLog;

/** Tampilan log aktivitas (DESIGN 19.12): label aksi dan ringkasan perubahan. Aksi yang belum dikenal tampil apa adanya. */
class AuditView
{
    private const LABELS = [
        'auth.login' => 'Login', 'auth.login_ip' => 'Login lewat IP terdaftar', 'auth.login_failed' => 'Login gagal',
        'auth.lockout' => 'Login diblokir sementara', 'auth.logout' => 'Logout',
        'user.created' => 'Akun dibuat', 'user.updated' => 'Akun diubah', 'user.role_changed' => 'Role diubah',
        'user.deactivated' => 'Akun dinonaktifkan', 'user.password_reset' => 'Kata sandi direset admin',
        'user.password_changed' => 'Kata sandi diganti',
        'report.uploaded' => 'Laporan diunggah', 'revision.uploaded' => 'Revisi diunggah', 'report.reprocessed' => 'Diproses ulang',
        'report.status_changed' => 'Status laporan berubah', 'report.approved_without_review' => 'Lolos pemeriksaan (tanpa reviewer)',
        'file.downloaded' => 'File diunduh', 'file.missing' => 'File tidak ditemukan',
        'extraction.started' => 'Ekstraksi dimulai', 'extraction.completed' => 'Ekstraksi selesai', 'extraction.failed' => 'Ekstraksi gagal',
        'extraction.reused' => 'Hasil ekstraksi dipakai ulang',
        'sanitization.completed' => 'Sensor data selesai', 'sanitization.failed' => 'Sensor data gagal',
        'validation.completed' => 'Validasi selesai', 'validation.failed' => 'Validasi gagal',
        'kb.document_created' => 'Dokumen KB dibuat', 'kb.document_updated' => 'Dokumen KB diubah',
        'kb.document_deactivated' => 'Dokumen KB dinonaktifkan', 'kb.version_uploaded' => 'Versi KB diunggah',
        'kb.version_ready' => 'Versi KB siap', 'kb.version_activated' => 'Versi KB diaktifkan', 'kb.ingest_failed' => 'Pemrosesan KB gagal',
        'kb.reembedded' => 'Embedding KB dibuat ulang',
        'rule.updated' => 'Aturan diubah', 'template.created' => 'Template dibuat', 'template.activated' => 'Template diaktifkan',
        'retention.file_purged' => 'File laporan dihapus (masa simpan)', 'retention.images_purged' => 'Gambar dihapus (masa simpan)',
        'ai.probed' => 'Uji endpoint AI', 'system.tools_checked' => 'Alat sistem diperiksa',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    /** Ringkasan satu baris: perubahan status, field yang berubah, atau isi singkat nilai sesudah. */
    public static function summary(AuditLog $log): string
    {
        $before = (array) $log->before;
        $after = (array) $log->after;

        if (isset($before['status'], $after['status']) && $before['status'] !== $after['status']) {
            return 'Status '.self::scalar($before['status']).' menjadi '.self::scalar($after['status']);
        }
        if ($before && $after) {
            $changed = array_keys(array_filter($after, fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));

            return $changed ? 'Diubah: '.implode(', ', array_slice($changed, 0, 4)).(count($changed) > 4 ? ', ...' : '') : '';
        }
        $parts = [];
        foreach ($after ?: $before as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $parts[] = $k.': '.self::scalar($v);
            }
            if (count($parts) === 3) {
                break;
            }
        }

        return implode(', ', $parts);
    }

    /** Nama objek yang mudah dibaca, mis. "Report #12". */
    public static function subject(AuditLog $log): string
    {
        return $log->subject_type ? trim($log->subject_type.($log->subject_id ? ' #'.$log->subject_id : '')) : '-';
    }

    private static function scalar(mixed $value): string
    {
        $text = match (true) {
            $value === null => '-',
            is_bool($value) => $value ? 'ya' : 'tidak',
            default => (string) $value,
        };

        return mb_strimwidth($text, 0, 60, '...');
    }
}
