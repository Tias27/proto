<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Models\AuditLog;
use App\Models\KbDocument;
use App\Models\Report;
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
        $recent = Report::ownedBy($user)->with('currentRevision.latestCompletedRun')->latest('updated_at')->limit(8)->get();
        $summaries = RunSummary::forReports($recent);
        // Laporan yang butuh tindakan: RETURNED (siap direvisi) dan FAILED.
        $needsAction = Report::ownedBy($user)->whereIn('status', [ReportStatus::Returned->value, ReportStatus::Failed->value])
            ->latest('updated_at')->get();

        return view('dashboard.pentester', compact('counts', 'recent', 'needsAction', 'summaries'));
    }

    private function reviewer(User $user): View
    {
        $counts = $this->countsByStatus(Report::query()->whereIn('status', ReportStatus::reviewerVisible()));
        $approvedThisMonth = Report::where('status', ReportStatus::Approved->value)
            ->where('status_changed_at', '>=', now()->startOfMonth())->count();
        $queue = Report::query()
            ->where(fn ($q) => $q->whereIn('status', [ReportStatus::PendingReview->value, ReportStatus::InReview->value])
                ->orWhere(fn ($q) => $q->where('status', ReportStatus::Returned->value)->where('status_source', 'ai')))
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
