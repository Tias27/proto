<?php

namespace App\Support;

use App\Models\FindingClassification;
use App\Models\Report;
use Illuminate\Support\Collection;

/** PRD 15.2: ringkasan per run (total, PASS, MINOR, MAJOR, penanda review manusia). */
class RunSummary
{
    /** @param iterable<int|null> $runIds @return array<int, object> */
    public static function forRuns(iterable $runIds): array
    {
        $ids = collect($runIds)->filter()->unique()->values()->all();
        if (! $ids) {
            return [];
        }

        return FindingClassification::whereIn('run_id', $ids)
            ->selectRaw("run_id, count(*) total, sum(class = 'PASS') pass, sum(class = 'MINOR') minor, sum(class = 'MAJOR') major, sum(needs_human_review) flagged")
            ->groupBy('run_id')->get()->keyBy('run_id')->all();
    }

    /** @param Collection<int, Report> $reports */
    public static function forReports(Collection $reports): array
    {
        return self::forRuns($reports->map(fn ($r) => $r->currentRevision?->latestCompletedRun?->id));
    }
}
