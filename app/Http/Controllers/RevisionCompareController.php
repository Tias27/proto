<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Services\Reports\RevisionComparison;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

// FR-REV-02, DESIGN 19.13: perbandingan dua revisi laporan. Akses mengikuti ReportPolicy::view (404 untuk laporan lain).
class RevisionCompareController extends Controller
{
    public function __invoke(Request $request, Report $report, RevisionComparison $comparison): View
    {
        Gate::authorize('view', $report);
        $data = $request->validate([
            'from' => ['nullable', 'integer'],
            'to' => ['nullable', 'integer'],
        ]);

        $revisions = $report->revisions()->with('latestCompletedRun:validation_runs.id,validation_runs.revision_id')
            ->orderBy('revision_no')->get(['id', 'report_id', 'revision_no', 'previous_revision_id', 'uploaded_by', 'created_at']);
        // Hanya revisi milik laporan ini yang dapat dipilih (SEC-13); ID lain selalu 404, juga saat baru ada satu revisi.
        $pick = fn (?int $id) => $id === null ? null : ($revisions->firstWhere('id', $id) ?? abort(404));
        $requestedTo = $pick($data['to'] ?? null);
        $requestedFrom = $pick($data['from'] ?? null);
        if ($revisions->count() < 2) {
            return view('reports.compare', ['report' => $report, 'revisions' => $revisions, 'from' => null, 'to' => null, 'result' => null]);
        }

        $to = $requestedTo ?? $revisions->firstWhere('id', $report->current_revision_id) ?? $revisions->last();
        $from = $requestedFrom
            ?? $revisions->firstWhere('id', $to->previous_revision_id)
            ?? $revisions->where('revision_no', '<', $to->revision_no)->last()
            ?? $revisions->firstWhere('id', '!=', $to->id);

        $result = $from->id === $to->id ? null : $comparison->compare($from, $to);

        return view('reports.compare', compact('report', 'revisions', 'from', 'to', 'result'));
    }
}
