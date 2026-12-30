<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Http\Controllers\Concerns\RespondsToUpload;
use App\Http\Requests\Reports\StoreReportRequest;
use App\Models\Report;
use App\Services\Reports\ReportUploadService;
use App\Support\ReportFilters;
use App\Support\RunSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

// DESIGN 11.2, 19.3 s.d. 19.5: daftar laporan pentester, unggah, detail laporan, dan polling status.
class ReportController extends Controller
{
    use RespondsToUpload;

    public function __construct(private readonly ReportUploadService $uploads) {}

    /** FR-PTR-01, FR-PTR-04, DESIGN 19.5: hanya laporan milik pengguna. */
    public function index(Request $request): View
    {
        $filters = ReportFilters::validate($request);
        $reports = ReportFilters::apply(Report::ownedBy($request->user()), $filters)
            ->with(['currentRevision.latestCompletedRun', 'currentRevision.file'])
            ->latest('updated_at')->paginate(15)->withQueryString();

        return view('reports.index', [
            'reports' => $reports,
            'filters' => $filters,
            'summaries' => RunSummary::forReports($reports->getCollection()),
            'statuses' => ReportStatus::cases(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Report::class);

        return view('reports.create');
    }

    /** FR-UPL-01 s.d. FR-UPL-04, FR-UPL-06. */
    public function store(StoreReportRequest $request): JsonResponse|RedirectResponse
    {
        [$info, $response] = $this->inspectUpload($request, $this->uploads, $request->file('file'));
        if ($response) {
            return $response;
        }

        $report = $this->uploads->createReport($request->user(), $request->safe()->only(['project_name', 'project_code', 'notes']), $request->file('file'), $info);

        return $this->uploaded($request, route('reports.show', $report), 'Laporan berhasil diunggah dan masuk antrean pemrosesan.');
    }

    /** FR-PTR-04, DESIGN 19.4: detail laporan dan daftar revisi. */
    public function show(Request $request, Report $report): View
    {
        Gate::authorize('view', $report);

        $report->load(['owner', 'claimer', 'currentRevision.file', 'currentRevision.extraction:id,revision_id,status,warnings,finding_count,unmatched_count', 'currentRevision.latestCompletedRun',
            'revisions.uploader', 'revisions.file', 'revisions.latestCompletedRun', 'notesList.author']);

        return view('reports.show', [
            'report' => $report,
            'current' => $report->currentRevision,
            'summaries' => RunSummary::forRuns($report->revisions->map(fn ($r) => $r->latestCompletedRun?->id)),
            'canRevise' => $request->user()->can('uploadRevision', $report),
            'pollInterval' => config('workflow.polling_interval_seconds'),
        ]);
    }

    /** DESIGN 11.3: polling status JSON. */
    public function status(Report $report): JsonResponse
    {
        Gate::authorize('view', $report);
        $revision = $report->currentRevision;

        return response()->json(['data' => [
            'report_id' => $report->id,
            'revision_no' => $report->latest_revision_no,
            'status' => $report->status->value,
            'label' => $report->statusLabelFor(request()->user()),
            'progress' => [
                'stage' => $revision?->processing_stage ?? $revision?->processing_status,
                'stage_label' => $revision?->stageLabel() ?? '',
                'done' => (int) $revision?->progress_done,
                'total' => (int) $revision?->progress_total,
            ],
            'updated_at' => $report->updated_at?->toIso8601ZuluString(),
        ], 'error' => null]);
    }
}
