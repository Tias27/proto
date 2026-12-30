<?php

namespace App\Support;

use App\Enums\FindingClass;
use App\Enums\ReportStatus;

/**
 * Tampilan v2: gaya baru dan bahasa awam (untuk audiens non-teknis). Dipratinjau di role pentester dulu;
 * setelah disetujui cukup ubah v2() agar berlaku untuk semua role.
 */
class Ui
{
    /** Gaya tampilan v2. */
    public static function v2(): bool
    {
        return (bool) auth()->user()?->isPentester();
    }

    /** Mode lengkap aktif: istilah resmi, semua kolom, dan rincian teknis ditampilkan (saklar di header). */
    public static function detail(): bool
    {
        return (bool) session('ui.detail', false);
    }

    /** Mode ringkas: bahasa awam dan rincian teknis dilipat/disembunyikan. Hanya di v2 dan bila mode lengkap mati. */
    public static function simple(): bool
    {
        return self::v2() && ! self::detail();
    }

    /** Label klasifikasi: bahasa awam di mode ringkas, istilah resmi PRD 15 selain itu. */
    public static function classLabel(FindingClass $class): string
    {
        return self::simple() ? $class->plainLabel() : $class->label();
    }

    /**
     * Kelompok status untuk tampilan ringkas: proc, failed, ret, rev, ok.
     * Mode lengkap tetap memakai label resmi per status (Report::statusLabelFor).
     */
    public static function statusGroup(ReportStatus $status): string
    {
        return match ($status) {
            ReportStatus::Queued, ReportStatus::Extracting, ReportStatus::Validating => 'proc',
            ReportStatus::Failed => 'failed',
            ReportStatus::Returned => 'ret',
            ReportStatus::PendingReview, ReportStatus::InReview => 'rev',
            ReportStatus::Approved => 'ok',
        };
    }

    public const GROUP_LABELS = [
        'proc' => 'Sedang diproses', 'failed' => 'Gagal diproses', 'ret' => 'Dikembalikan', 'rev' => 'Dicek reviewer', 'ok' => 'Disetujui',
    ];

    public const GROUP_PILLS = [
        'proc' => 'text-ink-600 bg-ink-100', 'failed' => 'text-ink-800 bg-ink-200', 'ret' => 'text-red-700 bg-red-50',
        'rev' => 'text-sky-700 bg-sky-50', 'ok' => 'text-emerald-700 bg-emerald-50',
    ];

    public static function reviewLabel(): string
    {
        return self::simple() ? 'Perlu dicek reviewer' : 'Perlu review manusia';
    }

    /** Tingkat severity dalam bahasa Indonesia, mis. "High" menjadi "Tinggi". */
    public static function severity(?string $severity): ?string
    {
        if ($severity === null || $severity === '') {
            return null;
        }

        return [
            'critical' => 'Kritis', 'high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah',
            'informational' => 'Informasi', 'info' => 'Informasi', 'none' => 'Tidak ada',
        ][mb_strtolower(trim($severity))] ?? $severity;
    }

    /**
     * Istilah teknis dalam teks sistem/AI diganti padanan awam di mode ringkas (bukan untuk kutipan laporan, yang harus
     * tetap persis). "Finding" dan "CVSS" tetap dipakai karena istilah standar; "field" menjadi "bagian".
     */
    public static function plain(?string $text): string
    {
        $text = (string) $text;
        if (! self::simple() || $text === '') {
            return $text;
        }

        return preg_replace(
            ['~\bField\b~u', '~\bfield\b~u'],
            ['Bagian', 'bagian'],
            $text,
        ) ?? $text;
    }
}
