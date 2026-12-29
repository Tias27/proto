<?php

namespace App\Enums;

// PRD 16.1 dan DESIGN 17.2. Satu sumber kebenaran untuk label, warna, dan ikon status.
enum ReportStatus: string
{
    case Queued = 'QUEUED';
    case Extracting = 'EXTRACTING';
    case Validating = 'VALIDATING';
    case Failed = 'FAILED';
    case Returned = 'RETURNED';
    case PendingReview = 'PENDING_REVIEW';
    case InReview = 'IN_REVIEW';
    case Approved = 'APPROVED';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Menunggu proses',
            self::Extracting => 'Mengekstrak',
            self::Validating => 'Memvalidasi',
            self::Failed => 'Gagal diproses',
            self::Returned => 'Dikembalikan',
            self::PendingReview => 'Menunggu review',
            self::InReview => 'Sedang direview',
            self::Approved => 'Disetujui',
        };
    }

    /** Kelas Tailwind badge: [teks, latar, border]. */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Queued, self::Extracting, self::Validating => 'text-slate-700 bg-slate-100 ring-slate-300',
            self::Failed => 'text-slate-800 bg-slate-200 ring-slate-400',
            self::Returned => 'text-red-700 bg-red-50 ring-red-200',
            self::PendingReview => 'text-sky-800 bg-sky-50 ring-sky-200',
            self::InReview => 'text-indigo-700 bg-indigo-50 ring-indigo-200',
            self::Approved => 'text-emerald-700 bg-emerald-50 ring-emerald-200',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Queued => 'clock',
            self::Extracting, self::Validating => 'spinner',
            self::Failed => 'exclamation',
            self::Returned => 'arrow-uturn',
            self::PendingReview => 'queue',
            self::InReview => 'user',
            self::Approved => 'check-double',
        };
    }

    public function isProcessing(): bool
    {
        return in_array($this, [self::Queued, self::Extracting, self::Validating], true);
    }

    /** Status yang terlihat oleh reviewer (DESIGN 12.4, Q-03 opsi b). */
    public static function reviewerVisible(): array
    {
        return [self::PendingReview->value, self::InReview->value, self::Approved->value, self::Returned->value];
    }
}
