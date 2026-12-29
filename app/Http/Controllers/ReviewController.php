<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReviewAction;
use App\Support\ReportFilters;
use App\Support\RunSummary;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

// DESIGN 19.6, 18: antrean review dan riwayat review. Aksi review (klaim, putusan) ada di tahap review.
class ReviewController extends Controller
{
    /** FR-RVW-01: PENDING_REVIEW, IN_REVIEW, dan RETURNED sumber AI (Q-03 b). */
    public function index(Request $request): View
    {
        $filters = ReportFilters::validate($request, ['claim' => ['nullable', Rule::in(['mine', 'unclaimed'])]]);
        // Filter status berlaku di dalam cakupan antrean (RETURNED hanya yang bersumber AI).
        $reports = ReportFilters::apply(Report::reviewQueue(), $filters)
            ->when(($filters['claim'] ?? null) === 'mine', fn ($q) => $q->where('claimed_by', $request->user()->id))
            ->when(($filters['claim'] ?? null) === 'unclaimed', fn ($q) => $q->whereNull('claimed_by'))
            ->with(['owner', 'claimer', 'currentRevision.latestCompletedRun'])
            ->orderBy('status_changed_at')->paginate(20)->withQueryString();

        return view('review.index', [
            'reports' => $reports,
            'filters' => $filters,
            'flagged' => RunSummary::forReports($reports->getCollection()),
            'statuses' => [ReportStatus::PendingReview, ReportStatus::InReview, ReportStatus::Returned],
        ]);
    }

    /** FR-RVW-07: laporan yang pernah diklaim reviewer ini. */
    public function history(Request $request): View
    {
        $filters = ReportFilters::validate($request);
        $reports = ReportFilters::apply(
            Report::whereIn('id', ReviewAction::select('report_id')->where('reviewer_id', $request->user()->id)), $filters)
            ->with(['owner', 'currentRevision.latestCompletedRun'])
            ->latest('updated_at')->paginate(20)->withQueryString();

        return view('review.history', [
            'reports' => $reports,
            'filters' => $filters,
            'summaries' => RunSummary::forReports($reports->getCollection()),
            'statuses' => ReportStatus::cases(),
        ]);
    }
}
