<?php

namespace App\Jobs;

use App\Enums\ReportStatus;
use App\Models\ReportRevision;
use App\Services\Sanitization\SanitizationFailed;
use App\Services\Sanitization\SanitizationService;
use App\Services\Workflow\ReportWorkflow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DESIGN 14: pipeline validasi satu revisi berstatus VALIDATING.
 * Langkah 1 (tahap ini): sensor teks dan gambar (FR-SAN). Bila tidak lengkap, data tidak dikirim ke AI dan
 * laporan menjadi FAILED dengan ERR-12 (BR-14).
 * Langkah berikutnya (retrieval KB, pemeriksaan CVSS, panggilan AI, klasifikasi) ditambahkan pada tahap validasi AI;
 * sampai saat itu laporan tetap berstatus VALIDATING setelah sensor selesai.
 */
class ValidateReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $revisionId) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('validate-'.$this->revisionId))->dontRelease()];
    }

    public function handle(SanitizationService $sanitizer, ReportWorkflow $workflow): void
    {
        $revision = ReportRevision::with('report')->find($this->revisionId);
        if (! $revision || $revision->report->status !== ReportStatus::Validating || $revision->report->current_revision_id !== $revision->id) {
            Log::info('ValidateReportJob dilewati: revisi tidak sedang divalidasi.', ['revision_id' => $this->revisionId]);

            return;
        }

        $revision->forceFill(['processing_status' => 'validating', 'processing_stage' => 'sanitization', 'progress_done' => 0, 'progress_total' => 0])->save();
        try {
            $sanitizer->run($revision);
        } catch (SanitizationFailed $e) {
            // Detail hanya berisi jenis dan lokasi kesalahan, tanpa nilai sensitif.
            Log::warning('Sensor gagal, data tidak dikirim ke AI.', ['revision_id' => $revision->id, 'detail' => mb_substr($e->getMessage(), 0, 300)]);
            $this->fail($revision, $workflow);

            return;
        }

        $revision->forceFill(['processing_stage' => null])->save();
    }

    /** Kegagalan fatal di luar penanganan di atas: jangan biarkan data terkirim atau laporan tertahan. */
    public function failed(?Throwable $e): void
    {
        $revision = ReportRevision::with('report')->find($this->revisionId);
        if ($revision && $revision->report->status === ReportStatus::Validating) {
            Log::error('ValidateReportJob gagal.', ['revision_id' => $this->revisionId, 'exception' => $e ? $e::class : null]);
            $this->fail($revision, app(ReportWorkflow::class));
        }
    }

    private function fail(ReportRevision $revision, ReportWorkflow $workflow): void
    {
        DB::transaction(function () use ($revision, $workflow) {
            $revision->forceFill(['processing_status' => 'failed', 'processing_stage' => null,
                'failure_code' => 'ERR-12', 'failure_message' => SanitizationFailed::USER_MESSAGE])->save();
            $workflow->transition($revision->report, ReportStatus::Failed, action: 'sanitization.failed', auditExtra: ['code' => 'ERR-12']);
        });
    }
}
