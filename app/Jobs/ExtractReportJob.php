<?php

namespace App\Jobs;

use App\Enums\ReportStatus;
use App\Models\ReportRevision;
use App\Services\Extraction\ExtractionFailed;
use App\Services\Extraction\ExtractionPipeline;
use App\Services\Workflow\ReportWorkflow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DESIGN 5.2: job ekstraksi satu revisi. Berjalan di background dan tidak memblokir request web (FR-EXT-05).
 * Tidak di-retry otomatis: kegagalan menjadi FAILED dan Admin dapat memproses ulang (FR-VAL-07).
 * Batas waktu diterapkan per proses CLI (DOC-09) karena timeout job tidak berlaku di Windows tanpa pcntl.
 */
class ExtractReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $revisionId) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('extract-'.$this->revisionId))->dontRelease()];
    }

    public function handle(ExtractionPipeline $pipeline): void
    {
        $revision = ReportRevision::with(['report', 'file'])->find($this->revisionId);
        if (! $revision || $revision->report->status !== ReportStatus::Queued || $revision->report->current_revision_id !== $revision->id) {
            Log::info('ExtractReportJob dilewati: revisi tidak lagi menunggu ekstraksi.', ['revision_id' => $this->revisionId]);

            return;
        }

        $pipeline->run($revision);
    }

    /** Kegagalan fatal di luar pipeline (mis. worker mati): pastikan laporan tidak tertahan di EXTRACTING. */
    public function failed(?Throwable $e): void
    {
        $revision = ReportRevision::with('report')->find($this->revisionId);
        if (! $revision || $revision->report->status !== ReportStatus::Extracting) {
            return;
        }
        Log::error('ExtractReportJob gagal.', ['revision_id' => $this->revisionId, 'exception' => $e ? $e::class : null]);
        $revision->forceFill(['processing_status' => 'failed', 'processing_stage' => null, 'failure_code' => 'ERR-03',
            'failure_message' => ExtractionFailed::MESSAGES['ERR-03']])->save();
        app(ReportWorkflow::class)->transition($revision->report, ReportStatus::Failed, action: 'extraction.failed', auditExtra: ['code' => 'ERR-03']);
    }
}
