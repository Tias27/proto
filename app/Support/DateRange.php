<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Filter rentang tanggal: tanggal dibaca dalam zona waktu tampilan lalu dikonversi ke UTC (PRD 17.2). */
class DateRange
{
    public static function apply(Builder $query, ?string $from, ?string $to, string $column = 'created_at'): Builder
    {
        $tz = config('app.display_timezone');

        return $query
            ->when($from, fn ($q, $d) => $q->where($column, '>=', CarbonImmutable::parse($d, $tz)->startOfDay()->utc()))
            ->when($to, fn ($q, $d) => $q->where($column, '<=', CarbonImmutable::parse($d, $tz)->endOfDay()->utc()));
    }
}
