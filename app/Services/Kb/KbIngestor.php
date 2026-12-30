<?php

namespace App\Services\Kb;

use App\Models\KbChunk;
use App\Models\KbChunkEmbedding;
use App\Models\KbDocument;
use App\Models\KbVersion;
use App\Services\Ai\AiCapabilities;
use App\Services\Ai\AiException;
use App\Services\Ai\EmbeddingProvider;
use App\Services\Audit\AuditLogger;
use App\Services\Extraction\ExtractionFailed;
use App\Services\Extraction\TempDir;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * DESIGN 6.1: ekstraksi, chunking, embedding, lalu aktivasi versi.
 *
 * - Embedding gagal sebagian: chunk ditandai gagal dan status versi "partial" (FR-KB-02). Versi tetap diaktifkan;
 *   chunk tanpa embedding tetap dapat ditemukan lewat FULLTEXT.
 * - Embedding tidak tersedia (model belum dikonfigurasi): status "unavailable", retrieval memakai FULLTEXT.
 * - Endpoint embedding bukan HTTPS: hanya dokumen DUMMY yang dikirim ke embedding (SEC-16, PRD 21.3).
 * - Ekstraksi gagal: versi "failed", versi aktif sebelumnya tetap dipakai.
 */
class KbIngestor
{
    public function __construct(
        private readonly KbTextExtractor $extractor,
        private readonly AiCapabilities $capabilities,
        private readonly EmbeddingProvider $embeddings,
        private readonly AuditLogger $audit,
    ) {}

    public function ingest(KbVersion $version): void
    {
        $version->loadMissing('document');
        try {
            $chunks = $this->chunks($version);
            if (! $chunks) {
                throw ExtractionFailed::unreadable('', 'Tidak ada teks yang dapat dibaca dari dokumen.');
            }
            $this->persistChunks($version, $chunks);
            $this->embed($version);
            $this->activate($version);
        } catch (Throwable $e) {
            $this->fail($version, $e);
        }
    }

    /** @return list<array<string, mixed>> */
    private function chunks(KbVersion $version): array
    {
        $disk = Storage::disk(config('documents.disk'));
        if (! $disk->exists($version->storage_key)) {
            throw new ExtractionFailed('ERR-11', 'File KB tidak ada di storage.', 'File dokumen KB tidak ditemukan.');
        }
        $kind = strtolower(pathinfo($version->storage_key, PATHINFO_EXTENSION));
        $tmp = new TempDir;
        try {
            // Salin ke folder kerja agar alat CLI tidak menyentuh file asli.
            $source = $tmp->file('source.'.$kind);
            copy($disk->path($version->storage_key), $source);
            $doc = $this->extractor->extract($source, $kind);
        } finally {
            $tmp->cleanup();
        }

        return KbChunker::fromConfig()->chunk($doc->blocks);
    }

    /** @param list<array<string, mixed>> $chunks */
    private function persistChunks(KbVersion $version, array $chunks): void
    {
        DB::transaction(function () use ($version, $chunks) {
            KbChunkEmbedding::whereIn('kb_chunk_id', KbChunk::where('kb_version_id', $version->id)->select('id'))->delete();
            KbChunk::where('kb_version_id', $version->id)->delete();
            $now = now();
            foreach (array_chunk($chunks, 200) as $batch) {
                KbChunk::insert(array_map(fn ($c) => [
                    'kb_version_id' => $version->id,
                    'ordinal' => $c['ordinal'],
                    'heading_path' => $c['heading_path'],
                    'page' => $c['page'],
                    'body' => $c['body'],
                    'char_count' => $c['char_count'],
                    'embedding_status' => 'pending',
                    'metadata' => $c['metadata'] ? json_encode($c['metadata']) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $batch));
            }
            $version->forceFill(['chunk_count' => count($chunks), 'embedded_count' => 0, 'embedding_status' => 'none'])->save();
        });
    }

    /**
     * Hitung ulang embedding satu versi (mis. setelah model embedding diganti; vektor model lain tidak dipakai, RAG-03).
     * Chunk dan status versi tidak berubah; hanya vektor dan status embedding.
     *
     * @return array{before: string, after: string, embedded: int, chunks: int}
     */
    public function reembed(KbVersion $version): array
    {
        $version->loadMissing('document');
        $before = $version->embedding_status.($version->embedding_model ? " ({$version->embedding_model})" : '');
        DB::transaction(function () use ($version) {
            KbChunkEmbedding::whereIn('kb_chunk_id', KbChunk::where('kb_version_id', $version->id)->select('id'))->delete();
            KbChunk::where('kb_version_id', $version->id)->update(['embedding_status' => 'pending']);
            $version->forceFill(['embedded_count' => 0, 'embedding_status' => 'none', 'embedding_model' => null])->save();
        });
        $this->embed($version);
        $after = $version->embedding_status.($version->embedding_model ? " ({$version->embedding_model})" : '');
        $this->audit->log('kb.reembedded', $version, before: ['embedding' => $before],
            after: ['embedding' => $after, 'embedded' => $version->embedded_count, 'chunks' => $version->chunk_count]);

        return ['before' => $before, 'after' => $after, 'embedded' => $version->embedded_count, 'chunks' => $version->chunk_count];
    }

    private function embed(KbVersion $version): void
    {
        $model = $this->capabilities->embeddingModel();
        if ($model === null || (! $this->capabilities->embeddingHttps() && ! $version->document->is_dummy)) {
            KbChunk::where('kb_version_id', $version->id)->update(['embedding_status' => 'skipped']);
            $version->forceFill(['embedding_status' => 'unavailable', 'embedding_model' => null])->save();

            return;
        }

        $done = 0;
        $failed = 0;
        KbChunk::where('kb_version_id', $version->id)->orderBy('ordinal')
            ->chunkById(max(1, (int) config('ai.rag.embedding_batch')), function ($batch) use ($version, &$done, &$failed) {
                try {
                    $vectors = $this->embeddings->embed(
                        $batch->map(fn (KbChunk $c) => $c->body)->values()->all(),
                        EmbeddingProvider::DOCUMENT,
                        $batch->map(fn (KbChunk $c) => self::embeddingTitle($version, $c))->values()->all(),
                    );
                    if (count($vectors) !== $batch->count()) {
                        throw new AiException('ERR-05', 'Jumlah vektor tidak sesuai jumlah teks.');
                    }
                } catch (AiException $e) {
                    Log::warning('Embedding chunk KB gagal.', ['chunk_ids' => $batch->modelKeys(), 'code' => $e->errorCode]);
                    KbChunk::whereKey($batch->modelKeys())->update(['embedding_status' => 'failed']);
                    $failed += $batch->count();

                    return;
                }
                DB::transaction(function () use ($batch, $vectors, &$done) {
                    foreach ($batch->values() as $i => $chunk) {
                        $vector = $vectors[$i];
                        KbChunkEmbedding::create([
                            'kb_chunk_id' => $chunk->id,
                            'model' => $this->embeddings->modelName(),
                            'dimension' => count($vector),
                            'vector' => KbChunkEmbedding::pack($vector),
                        ]);
                    }
                    KbChunk::whereKey($batch->modelKeys())->update(['embedding_status' => 'done']);
                    $done += $batch->count();
                });
            });

        $version->forceFill([
            'embedded_count' => $done,
            'embedding_model' => $this->embeddings->modelName(),
            'embedding_status' => match (true) {
                $failed === 0 => 'complete',
                $done === 0 => 'failed',
                default => 'partial',
            },
        ])->save();
    }

    /** DESIGN 8.3: versi baru aktif, versi aktif lama menjadi superseded. Dokumen nonaktif tidak diaktifkan diam-diam. */
    private function activate(KbVersion $version): void
    {
        DB::transaction(function () use ($version) {
            $doc = KbDocument::lockForUpdate()->findOrFail($version->kb_document_id);
            $previous = KbVersion::where('kb_document_id', $doc->id)->where('status', 'active')->whereKeyNot($version->id)->lockForUpdate()->get();
            if (! $doc->is_active) {
                $version->forceFill(['status' => 'inactive', 'error_message' => null])->save();
                $this->audit->log('kb.version_ready', $version, after: ['status' => 'inactive', 'chunks' => $version->chunk_count]);

                return;
            }
            KbVersion::whereKey($previous->modelKeys())->update(['status' => 'superseded']);
            $version->forceFill(['status' => 'active', 'activated_at' => now(), 'error_message' => null])->save();
            $this->audit->log('kb.version_activated', $version,
                before: ['active_version' => $previous->pluck('version_no')->first()],
                after: ['active_version' => $version->version_no, 'chunks' => $version->chunk_count,
                    'embedding_status' => $version->embedding_status, 'embedded' => $version->embedded_count]);
        });
    }

    private function fail(KbVersion $version, Throwable $e): void
    {
        $message = $e instanceof ExtractionFailed ? $e->getMessage() : ExtractionFailed::MESSAGES['ERR-13'];
        Log::error('Ingest KB gagal.', ['kb_version_id' => $version->id, 'exception' => $e::class,
            'detail' => $e instanceof ExtractionFailed ? $e->detail : null]);
        DB::transaction(function () use ($version, $message, $e) {
            KbChunkEmbedding::whereIn('kb_chunk_id', KbChunk::where('kb_version_id', $version->id)->select('id'))->delete();
            KbChunk::where('kb_version_id', $version->id)->delete();
            $version->forceFill(['status' => 'failed', 'chunk_count' => 0, 'embedded_count' => 0, 'embedding_status' => 'none',
                'error_message' => mb_substr($message, 0, 255)])->save();
            $this->audit->log('kb.ingest_failed', $version, after: ['code' => $e instanceof ExtractionFailed ? $e->errorCode : 'ERR-13']);
        });
    }

    /** Judul chunk untuk embedding: judul dokumen dan jalur heading. */
    public static function embeddingTitle(KbVersion $version, KbChunk $chunk): string
    {
        return trim($version->document->title.($chunk->heading_path ? ' > '.$chunk->heading_path : ''));
    }
}
