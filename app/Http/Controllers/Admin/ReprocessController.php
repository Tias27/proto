<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportStatus;
use App\Events\RevisionQueued;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Services\Workflow\ReportWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * FR-VAL-07: Admin memproses ulang laporan FAILED (FAILED -> QUEUED, PRD 16.2).
 * Revisi yang sama diproses ulang. Hasil ekstraksi yang sudah tersimpan dipakai ulang (FR-EXT-06).
 */
class ReprocessController extends Controller
{
    public function __invoke(Request $request, Report $report, ReportWorkflow $workflow): RedirectResponse
    {
        $decision = Gate::inspect('reprocess', $report);
        if ($decision->denied()) {
            return back()->with('error', 'Hanya laporan berstatus Gagal diproses yang dapat diproses ulang.');
        }

        $workflow->transition($report, ReportStatus::Queued,
            action: 'report.reprocessed',
            actorId: $request->user()->id,
            within: function (Report $locked) {
                $locked->currentRevision()->firstOrFail()->forceFill([
                    'processing_status' => 'queued', 'processing_stage' => 'queued', 'progress_done' => 0, 'progress_total' => 0,
                    'failure_code' => null, 'failure_message' => null,
                ])->save();
            },
        );
        RevisionQueued::dispatch($report->current_revision_id);

        return redirect()->route('reports.show', $report)->with('success', 'Laporan masuk antrean untuk diproses ulang.');
    }
}
