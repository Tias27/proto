<?php

namespace App\Services\Workflow;

use App\Enums\ReportStatus as S;
use App\Models\Report;
use App\Services\Audit\AuditLogger;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * State machine status laporan (PRD 16.2, DESIGN 13.3).
 * Setiap transisi: transaksi + penguncian baris laporan + satu entri audit log dengan status sebelum dan sesudah.
 */
class ReportWorkflow
{
    /** @var array<string, list<string>> */
    public const TRANSITIONS = [
        'QUEUED' => ['EXTRACTING'],
        'EXTRACTING' => ['VALIDATING', 'FAILED'],
        'VALIDATING' => ['RETURNED', 'PENDING_REVIEW', 'FAILED'],
        'FAILED' => ['QUEUED'],
        'RETURNED' => ['QUEUED', 'IN_REVIEW'],
        'PENDING_REVIEW' => ['IN_REVIEW'],
        'IN_REVIEW' => ['PENDING_REVIEW', 'RETURNED', 'APPROVED'],
        'APPROVED' => [],
    ];

    /**
     * Transisi tambahan bila tahap reviewer dimatikan (config workflow.review_enabled = false): hasil validasi tanpa
     * MAJOR langsung APPROVED, dan PENDING_REVIEW yang tertinggal dari mode review dapat ditutup (reports:approve-pending).
     *
     * @var array<string, list<string>>
     */
    public const WITHOUT_REVIEW = [
        'VALIDATING' => ['APPROVED'],
        'PENDING_REVIEW' => ['APPROVED'],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public static function reviewEnabled(): bool
    {
        return (bool) config('workflow.review_enabled');
    }

    public static function allowed(S $from, S $to): bool
    {
        $next = self::TRANSITIONS[$from->value] ?? [];
        if (! self::reviewEnabled()) {
            $next = [...$next, ...self::WITHOUT_REVIEW[$from->value] ?? []];
        }

        return in_array($to->value, $next, true);
    }

    /**
     * @param  array<string, mixed>  $attributes  kolom tambahan yang ikut diubah bersama status
     * @param  Closure(Report): void|null  $guard  pemeriksaan tambahan di dalam kunci (lempar exception untuk menolak)
     * @param  Closure(Report): void|null  $within  pekerjaan lain dalam transaksi yang sama
     */
    public function transition(
        Report $report,
        S $to,
        array $attributes = [],
        string $action = 'report.status_changed',
        ?int $actorId = null,
        ?Closure $guard = null,
        ?Closure $within = null,
        array $auditExtra = [],
    ): Report {
        return DB::transaction(function () use ($report, $to, $attributes, $action, $actorId, $guard, $within, $auditExtra) {
            /** @var Report $locked */
            $locked = Report::whereKey($report->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! self::allowed($from, $to)) {
                throw new InvalidTransition($from, $to);
            }
            if ($guard) {
                $guard($locked);
            }

            $before = ['status' => $from->value, 'status_source' => $locked->status_source];
            $locked->fill($attributes + ['status' => $to, 'status_changed_at' => now()]);
            if ($to !== S::Returned && ! array_key_exists('status_source', $attributes)) {
                $locked->status_source = null;
            }
            $locked->save();

            if ($within) {
                $within($locked);
            }

            $this->audit->log($action, $locked,
                before: $before,
                after: ['status' => $to->value, 'status_source' => $locked->status_source] + $auditExtra,
                reportId: $locked->id,
                actorId: $actorId,
            );

            $report->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
