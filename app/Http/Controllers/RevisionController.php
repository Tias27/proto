<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsToUpload;
use App\Http\Requests\Reports\StoreRevisionRequest;
use App\Models\Report;
use App\Models\ReportRevision;
use App\Services\Reports\ReportUploadService;
use App\Support\RunSummary;
use App\Support\ValidationResultView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

// FR-UPL-05, FR-REV-01, FR-PTR-04: unggah revisi dan halaman satu revisi.
class RevisionController extends Controller
{
    use RespondsToUpload;

    public function __construct(private readonly ReportUploadService $uploads) {}

    public function create(Request $request, Report $report): View|RedirectResponse
    {
        $decision = Gate::inspect('uploadRevision', $report);
        if ($decision->status() === 404) {
            abort(404);
        }
        if ($decision->denied()) {
            return redirect()->route('reports.show', $report)->with('error', $decision->message());
        }

        // DESIGN 19.3 mode revisi: tampil ringkasan catatan pengembalian di atas form.
        $report->load('currentRevision.file');
        $returnNotes = $report->notesList()->with('author')
            ->where('revision_id', $report->current_revision_id)->whereNull('finding_id')->get();

        return view('reports.revisions.create', compact('report', 'returnNotes'));
    }

    public function store(StoreRevisionRequest $request, Report $report): JsonResponse|RedirectResponse
    {
        [$info, $response] = $this->inspectUpload($request, $this->uploads, $request->file('file'));
        if ($response) {
            return $response;
        }

        $revision = $this->uploads->createRevision($report, $request->user(), $request->validated('notes'), $request->file('file'), $info);

        return $this->uploaded($request, route('reports.show', $report),
            "Revisi {$revision->revision_no} berhasil diunggah dan masuk antrean pemrosesan.");
    }

    /** FR-PTR-02, FR-PTR-03, FR-PTR-04, DESIGN 19.4: hasil validasi satu revisi. */
    public function show(Report $report, ReportRevision $revision): View
    {
        Gate::authorize('view', $report);

        $revision->load(['uploader', 'file', 'extraction:id,revision_id,status,warnings,finding_count,unmatched_count',
            'findings' => fn ($q) => $q->orderBy('ordinal')->select(['id', 'revision_id', 'ordinal', 'ref', 'title', 'description', 'cvss_score_raw', 'cvss_score',
                'cvss_vector', 'severity', 'affected_resources', 'standards', 'recommendation', 'evidence_text', 'risk', 'template_match', 'warnings']),
            'latestCompletedRun',
            'images' => fn ($q) => $q->orderBy('order_no')->select(['id', 'revision_id', 'finding_id', 'image_ref', 'mime', 'width', 'height', 'page', 'order_no', 'ocr_confidence', 'link_confidence', 'field_key', 'sensor_status', 'redacted_boxes', 'sensor_note', 'sanitized_storage_key', 'purged_at'])]);
        $summary = RunSummary::forRuns([$revision->latestCompletedRun?->id])[$revision->latestCompletedRun?->id ?? 0] ?? null;
        $result = $revision->latestCompletedRun ? new ValidationResultView($revision->latestCompletedRun, $revision) : null;

        return view('reports.revisions.show', compact('report', 'revision', 'summary', 'result'));
    }
}
