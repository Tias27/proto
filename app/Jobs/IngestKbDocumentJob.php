<?php

namespace App\Jobs;

use App\Models\KbVersion;
use App\Services\Kb\KbIngestor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DESIGN 6.1: pemrosesan satu versi KB di background. Tidak di-retry otomatis;
 * versi yang gagal dapat diunggah ulang oleh Admin.
 */
class IngestKbDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $versionId)
    {
        $this->afterCommit();
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('kb-ingest-'.$this->versionId))->dontRelease()];
    }

    public function handle(KbIngestor $ingestor): void
    {
        $version = KbVersion::with('document')->find($this->versionId);
        if (! $version || $version->status !== 'processing') {
            Log::info('IngestKbDocumentJob dilewati: versi tidak menunggu pemrosesan.', ['kb_version_id' => $this->versionId]);

            return;
        }
        $ingestor->ingest($version);
    }

    /** Kegagalan fatal di luar ingestor (mis. worker mati): versi tidak tertahan di "processing". */
    public function failed(?Throwable $e): void
    {
        Log::error('IngestKbDocumentJob gagal.', ['kb_version_id' => $this->versionId, 'exception' => $e ? $e::class : null]);
        KbVersion::whereKey($this->versionId)->where('status', 'processing')
            ->update(['status' => 'failed', 'error_message' => 'Terjadi kesalahan. Silakan coba beberapa saat lagi.']);
    }
}
