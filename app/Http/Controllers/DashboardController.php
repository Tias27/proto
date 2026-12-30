<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Models\AuditLog;
use App\Models\KbDocument;
use App\Models\Report;
use App\Models\ReportRevision;
use App\Models\Setting;
use App\Models\User;
use App\Models\ValidationRun;
use App\Services\Documents\ToolChecker;
use App\Support\RunSummary;
use Illuminate\Http\Request;
use Illuminate\View\View;

// FR-DSH-01: dashboard sesuai role.
class DashboardController extends Controller
{
    public function __invoke(Request $request, ToolChecker $tools): View
    {
        $user = $request->user();

        return match (true) {
            $user->isPentester() => $this->pentester($user),
            $user->isReviewer() => $this->reviewer($user),
            default => $this->admin($tools),
        };
    }

    private function countsByStatus($query): array
    {
        return $query->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->all();
    }

    private function pentester(User $user): View
    {
        $counts = $this->countsByStatus(Report::ownedBy($user));
        $recent = Report::ownedBy($user)->with(['currentRevision.latestCompletedRun', 'currentRevision.file'])
            ->latest('updated_at')->limit(10)->get();
        // Laporan yang butuh tindakan: RETURNED (siap direvisi) dan FAILED.
        $needsAction = Report::ownedBy($user)->whereIn('status', [ReportStatus::Returned->value, ReportStatus::Failed->value])
            ->with('currentRevision.latestCompletedRun')->latest('updated_at')->get();
        $summaries = RunSummary::forReports($recent->concat($needsAction));

        // Hasil finding dari revisi terkini semua laporan milik pentester (PRD 15.2).
        $findingTotals = ['total' => 0, 'major' => 0, 'minor' => 0, 'pass' => 0, 'flagged' => 0];
        $runIds = ReportRevision::whereIn('id', Report::ownedBy($user)->whereNotNull('current_revision_id')->select('current_revision_id'))
            ->with('latestCompletedRun')->get()->map(fn ($rev) => $rev->latestCompletedRun?->id);
        foreach (RunSummary::forRuns($runIds) as $s) {
            foreach ($findingTotals as $k => $_) {
                $findingTotals[$k] += (int) $s->{$k};
            }
        }

        return view('dashboard.pentester', compact('counts', 'recent', 'needsAction', 'summaries', 'findingTotals')
            + ['uploads' => $this->uploadsLastWeek($user)]);
    }

    /**
     * Unggahan 7 hari terakhir per hari (zona waktu tampilan): laporan baru (revisi 1) dan revisi lanjutan.
     *
     * @return array{days: list<array{label: string, date: string, new: int, revisions: int}>, new: int, revisions: int, approved: int}
     */
    private function uploadsLastWeek(User $user): array
    {
        $tz = config('app.display_timezone');
        $start = now($tz)->startOfDay()->subDays(6);
        $rows = ReportRevision::whereIn('report_id', Report::ownedBy($user)->select('id'))
            ->where('created_at', '>=', $start->copy()->utc())->get(['revision_no', 'created_at']);

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $start->copy()->addDays($i);
            $days[$d->toDateString()] = ['label' => $i === 6 ? 'Hari ini' : $d->locale('id')->translatedFormat('D'),
                'date' => $d->locale('id')->translatedFormat('l, j F'), 'new' => 0, 'revisions' => 0];
        }
        foreach ($rows as $r) {
            $key = $r->created_at->setTimezone($tz)->toDateString();
            if (isset($days[$key])) {
                $days[$key][$r->revision_no > 1 ? 'revisions' : 'new']++;
            }
        }

        return [
            'days' => array_values($days),
            'new' => array_sum(array_column($days, 'new')),
            'revisions' => array_sum(array_column($days, 'revisions')),
            'approved' => Report::ownedBy($user)->where('status', ReportStatus::Approved->value)
                ->where('status_changed_at', '>=', $start->copy()->utc())->count(),
        ];
    }

    private function reviewer(User $user): View
    {
        $counts = $this->countsByStatus(Report::query()->whereIn('status', ReportStatus::reviewerVisible()));
        $approvedThisMonth = Report::where('status', ReportStatus::Approved->value)
            ->where('status_changed_at', '>=', now()->startOfMonth())->count();
        $queue = Report::reviewQueue()
            ->with(['owner', 'claimer', 'currentRevision.latestCompletedRun'])
            ->orderBy('status_changed_at')->limit(10)->get();
        $flagged = RunSummary::forReports($queue);
        $mine = Report::where('claimed_by', $user->id)->count();

        return view('dashboard.reviewer', compact('counts', 'approvedThisMonth', 'queue', 'flagged', 'mine'));
    }

    private function admin(ToolChecker $tools): View
    {
        return view('dashboard.admin', [
            'activeUsers' => User::where('is_active', true)->count(),
            'activeKb' => KbDocument::where('is_active', true)->whereHas('activeVersion')->count(),
            'counts' => $this->countsByStatus(Report::query()),
            'failedRuns' => ValidationRun::where('status', 'failed')->where('started_at', '>=', now()->subDays(7))->count(),
            'recentAudit' => AuditLog::with('actor')->latest('id')->limit(10)->get(),
            'tools' => $tools->status(),
            'probe' => Setting::get('ai.probe'),
            'recurringAiFailures' => ValidationRun::where('status', 'failed')->whereIn('error_code', ['ERR-05', 'ERR-04'])
                ->where('started_at', '>=', now()->subDay())->count(),
        ]);
    }
}
