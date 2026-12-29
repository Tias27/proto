<?php

namespace App\Support;

use App\Enums\ReportStatus;
use Carbon\CarbonImmutable;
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
        $tz = config('app.display_timezone');

        return $query
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            // Rentang tanggal dibaca dalam zona waktu tampilan lalu dikonversi ke UTC (PRD 17.2).
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', CarbonImmutable::parse($d, $tz)->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', CarbonImmutable::parse($d, $tz)->endOfDay()->utc()))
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
