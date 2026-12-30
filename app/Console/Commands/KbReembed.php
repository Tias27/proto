<?php

namespace App\Console\Commands;

use App\Models\KbVersion;
use App\Services\Ai\AiCapabilities;
use App\Services\Kb\KbIngestor;
use Illuminate\Console\Command;

/**
 * RAG-03/RAG-07: hitung ulang embedding versi KB aktif yang belum memakai model embedding saat ini
 * (belum pernah di-embed, gagal sebagian, atau memakai model lain). Isi chunk tidak diubah.
 */
class KbReembed extends Command
{
    protected $signature = 'kb:reembed {--all : Proses ulang semua versi aktif, termasuk yang sudah lengkap}';

    protected $description = 'Hitung ulang embedding chunk knowledge base aktif dengan model embedding saat ini';

    public function handle(KbIngestor $ingestor, AiCapabilities $caps): int
    {
        $model = $caps->embeddingModel();
        if ($model === null) {
            $this->error('Embedding belum dikonfigurasi (AI_EMBEDDING_MODEL, AI_EMBEDDING_BASE_URL, AI_EMBEDDING_API_KEY).');

            return self::FAILURE;
        }

        $versions = KbVersion::with('document')->where('status', 'active')
            ->when(! $this->option('all'), fn ($q) => $q->where(fn ($w) => $w
                ->where('embedding_status', '!=', 'complete')->orWhere('embedding_model', '!=', $model)->orWhereNull('embedding_model')))
            ->orderBy('id')->get();
        if ($versions->isEmpty()) {
            $this->info("Semua versi aktif sudah memakai {$model}.");

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($versions as $v) {
            $r = $ingestor->reembed($v);
            $failed += $v->embedding_status === 'complete' ? 0 : 1;
            $this->line(sprintf('  %-50s v%d  %s -> %s  (%d/%d chunk)', mb_strimwidth($v->document->title, 0, 50, '…'), $v->version_no,
                $r['before'], $r['after'], $r['embedded'], $r['chunks']));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
