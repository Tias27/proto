<?php

namespace App\Support;

use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Filter daftar laporan (DESIGN 19.5): status, rentang tanggal unggah, pencarian judul proyek.
 * Dipakai bersama oleh daftar pentester, antrean reviewer, riwayat reviewer, dan daftar admin.
 */
class ReportFilters
{
    /** @return array<string, mixed> */
    public static function validate(Request $request, array $extra = []): array
    {
        return $request->validate([
            'status' => ['nullable', Rule::enum(ReportStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
        ] + $extra);
    }

    public static function apply(Builder $query, array $filters): Builder
    {
        return DateRange::apply($query, $filters['from'] ?? null, $filters['to'] ?? null)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['q'] ?? null, function ($q, $s) {
                $like = '%'.addcslashes($s, '%_\\').'%';
                $q->where(fn ($w) => $w->where('project_name', 'like', $like)->orWhere('project_code', 'like', $like));
            });
    }

    public static function active(array $filters): bool
    {
        return (bool) array_filter($filters, fn ($v) => $v !== null && $v !== '');
    }
}
