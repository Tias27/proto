<?php

namespace App\Jobs;

use App\Enums\ReportStatus;
use App\Models\ReportRevision;
use App\Services\Ai\AiException;
use App\Services\Kb\KbNotActive;
use App\Services\Sanitization\SanitizationFailed;
use App\Services\Sanitization\SanitizationService;
use App\Services\Validation\ValidationFailed;
use App\Services\Validation\ValidationPipeline;
use App\Services\Workflow\ReportWorkflow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DESIGN 14: pipeline validasi satu revisi berstatus VALIDATING.
 * 1. Sensor teks dan gambar (FR-SAN). Tidak lengkap: data tidak dikirim ke AI, FAILED ERR-12 (BR-14).
 * 2. ValidationPipeline: retrieval KB, pemeriksaan kode, AI per finding, klasifikasi, status laporan.
 * ERR-05 (layanan AI tidak terjangkau setelah retry HTTP): antre ulang otomatis sesuai validation.ai_requeue_minutes
 * (keputusan pengguna), lalu FAILED; Admin dapat memproses ulang (FR-VAL-07).
 */
class ValidateReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $revisionId, public readonly int $requeue = 0) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('validate-'.$this->revisionId))->dontRelease()->expireAfter($this->timeout + 60)];
    }

    public function handle(SanitizationService $sanitizer, ReportWorkflow $workflow, ValidationPipeline $pipeline): void
    {
        $revision = ReportRevision::with('report')->find($this->revisionId);
        if (! $revision || $revision->report->status !== ReportStatus::Validating || $revision->report->current_revision_id !== $revision->id) {
            Log::info('ValidateReportJob dilewati: revisi tidak sedang divalidasi.', ['revision_id' => $this->revisionId]);

            return;
        }
        // DESIGN 14.2: hasil run yang sudah selesai tidak ditulis ulang.
        if ($revision->runs()->where('status', 'completed')->exists()) {
            Log::warning('ValidateReportJob dilewati: revisi sudah memiliki run selesai.', ['revision_id' => $revision->id]);

            return;
        }

        $revision->forceFill(['processing_status' => 'validating', 'processing_stage' => 'sanitization', 'progress_done' => 0, 'progress_total' => 0,
            'failure_code' => null, 'failure_message' => null])->save();
        try {
            $sanitized = $sanitizer->run($revision);
        } catch (SanitizationFailed $e) {
            // Detail hanya berisi jenis dan lokasi kesalahan, tanpa nilai sensitif.
            Log::warning('Sensor gagal, data tidak dikirim ke AI.', ['revision_id' => $revision->id, 'detail' => mb_substr($e->getMessage(), 0, 300)]);
            $this->fail($revision, $workflow, 'ERR-12', SanitizationFailed::USER_MESSAGE, 'sanitization.failed');

            return;
        }

        try {
            $pipeline->run($revision, $sanitized);
        } catch (KbNotActive $e) {
            $this->fail($revision, $workflow, 'ERR-07', $e->getMessage());
        } catch (ValidationFailed $e) {
            Log::warning('Validasi gagal.', ['revision_id' => $revision->id, 'code' => $e->errorCode, 'detail' => mb_substr($e->getMessage(), 0, 300)]);
            $this->fail($revision, $workflow, $e->errorCode, $e->userMessage());
        } catch (AiException $e) {
            Log::warning('Panggilan AI gagal.', ['revision_id' => $revision->id, 'code' => $e->errorCode, 'http_status' => $e->httpStatus, 'requeue' => $this->requeue]);
            $delays = (array) config('validation.ai_requeue_minutes');
            if ($e->errorCode === 'ERR-05' && $this->requeue < count($delays)) {
                $revision->forceFill(['processing_stage' => 'waiting_ai', 'failure_code' => 'ERR-05', 'failure_message' => $e->userMessage()])->save();
                self::dispatch($revision->id, $this->requeue + 1)->delay(now()->addMinutes((int) $delays[$this->requeue]));

                return;
            }
            $this->fail($revision, $workflow, $e->errorCode, $e->userMessage());
        }
    }

    /** Kegagalan fatal di luar penanganan di atas (mis. timeout worker): jangan biarkan laporan tertahan. */
    public function failed(?Throwable $e): void
    {
        $revision = ReportRevision::with('report')->find($this->revisionId);
        if ($revision && $revision->report->status === ReportStatus::Validating) {
            Log::error('ValidateReportJob gagal.', ['revision_id' => $this->revisionId, 'exception' => $e ? $e::class : null]);
            $this->fail($revision, app(ReportWorkflow::class), 'ERR-13', 'Terjadi kesalahan. Silakan coba beberapa saat lagi.');
        }
    }

    private function fail(ReportRevision $revision, ReportWorkflow $workflow, string $code, string $message, string $action = 'validation.failed'): void
    {
        DB::transaction(function () use ($revision, $workflow, $code, $message, $action) {
            $revision->forceFill(['processing_status' => 'failed', 'processing_stage' => null,
                'failure_code' => $code, 'failure_message' => $message])->save();
            $workflow->transition($revision->report, ReportStatus::Failed, action: $action, auditExtra: ['code' => $code]);
        });
    }
}
