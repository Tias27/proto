<?php

namespace App\Services\Kb;

use App\Jobs\IngestKbDocumentJob;
use App\Models\KbDocument;
use App\Models\KbVersion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\FileInspector;
use App\Services\Documents\InvalidDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * FR-KB-01, FR-KB-03, FR-KB-05, DESIGN 8.3: unggah dokumen dan versi KB, serta penonaktifan.
 * File disimpan privat dengan nama UUID (SEC-05). Pemrosesan isi berjalan di IngestKbDocumentJob.
 */
class KbService
{
    public function __construct(
        private readonly FileInspector $inspector,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * FR-KB-01: pemeriksaan file sama dengan unggahan laporan (UPL-02).
     *
     * @return array{kind: string, mime: string, sha256: string}
     *
     * @throws InvalidDocument
     */
    public function inspect(string $path, string $originalName): array
    {
        $info = $this->inspector->inspect($path, $originalName, config('documents.kb_extensions'));

        return $info + ['sha256' => hash_file('sha256', $path)];
    }

    /** @param array{title: string, category: string, effective_date: string, is_dummy?: bool} $meta */
    public function createDocument(User $admin, array $meta, string $path, string $originalName, array $info): KbVersion
    {
        $key = $this->store($path, $info['kind']);
        try {
            $version = DB::transaction(function () use ($admin, $meta, $path, $originalName, $info, $key) {
                $doc = KbDocument::create([
                    'title' => $meta['title'],
                    'category' => $meta['category'],
                    'effective_date' => $meta['effective_date'],
                    'is_active' => true,
                    'is_dummy' => (bool) ($meta['is_dummy'] ?? false),
                    'created_by' => $admin->id,
                ]);
                $this->audit->log('kb.document_created', $doc, after: [
                    'title' => $doc->title, 'category' => $doc->category,
                    'effective_date' => $doc->effective_date->toDateString(), 'is_dummy' => $doc->is_dummy,
                ], actorId: $admin->id);

                return $this->insertVersion($doc, $admin, $path, $originalName, $info, $key);
            });
        } catch (Throwable $e) {
            Storage::disk(config('documents.disk'))->delete($key);
            throw $e;
        }
        IngestKbDocumentJob::dispatch($version->id);

        return $version;
    }

    /**
     * FR-KB-03: versi baru. Versi aktif lama tetap dipakai sampai versi baru selesai diproses.
     * Unggahan versi baru pada dokumen nonaktif mengaktifkan dokumen kembali setelah pemrosesan selesai.
     *
     * @throws InvalidDocument bila isi sama dengan versi aktif
     */
    public function addVersion(KbDocument $doc, User $admin, string $path, string $originalName, array $info, ?string $effectiveDate = null): KbVersion
    {
        $key = $this->store($path, $info['kind']);
        try {
            $version = DB::transaction(function () use ($doc, $admin, $path, $originalName, $info, $key, $effectiveDate) {
                $doc = KbDocument::lockForUpdate()->findOrFail($doc->id);
                if (KbVersion::where('kb_document_id', $doc->id)->whereIn('status', ['active', 'processing'])->where('sha256', $info['sha256'])->exists()) {
                    throw new InvalidDocument('Isi file sama dengan versi yang sedang aktif atau sedang diproses.');
                }
                $before = ['is_active' => $doc->is_active, 'effective_date' => $doc->effective_date->toDateString()];
                $doc->forceFill(array_filter(['is_active' => true, 'effective_date' => $effectiveDate], fn ($v) => $v !== null))->save();
                if ($before !== ['is_active' => $doc->is_active, 'effective_date' => $doc->effective_date->toDateString()]) {
                    $this->audit->log('kb.document_updated', $doc, before: $before,
                        after: ['is_active' => $doc->is_active, 'effective_date' => $doc->effective_date->toDateString()], actorId: $admin->id);
                }

                return $this->insertVersion($doc, $admin, $path, $originalName, $info, $key);
            });
        } catch (Throwable $e) {
            Storage::disk(config('documents.disk'))->delete($key);
            throw $e;
        }
        IngestKbDocumentJob::dispatch($version->id);

        return $version;
    }

    /** FR-KB-05, DESIGN 8.3: versi aktif menjadi inactive. Chunk tetap tersimpan untuk penelusuran. */
    public function deactivate(KbDocument $doc, User $admin): void
    {
        DB::transaction(function () use ($doc, $admin) {
            $doc = KbDocument::lockForUpdate()->findOrFail($doc->id);
            $active = KbVersion::where('kb_document_id', $doc->id)->where('status', 'active')->lockForUpdate()->get();
            $doc->forceFill(['is_active' => false])->save();
            KbVersion::whereKey($active->modelKeys())->update(['status' => 'inactive']);
            $this->audit->log('kb.document_deactivated', $doc,
                before: ['is_active' => true, 'active_versions' => $active->pluck('version_no')->all()],
                after: ['is_active' => false], actorId: $admin->id);
        });
    }

    private function insertVersion(KbDocument $doc, User $admin, string $path, string $originalName, array $info, string $key): KbVersion
    {
        $no = (int) KbVersion::where('kb_document_id', $doc->id)->lockForUpdate()->max('version_no') + 1;
        $version = KbVersion::create([
            'kb_document_id' => $doc->id,
            'version_no' => $no,
            'sha256' => $info['sha256'],
            'storage_key' => $key,
            'original_name' => mb_substr(basename(str_replace('\\', '/', $originalName)), 0, 255),
            'mime' => $info['mime'],
            'size' => filesize($path),
            'status' => 'processing',
            'uploaded_by' => $admin->id,
        ]);
        $this->audit->log('kb.version_uploaded', $version, after: [
            'document_id' => $doc->id, 'version_no' => $no, 'sha256' => $info['sha256'], 'size' => $version->size, 'kind' => $info['kind'],
        ], actorId: $admin->id);

        return $version;
    }

    private function store(string $path, string $kind): string
    {
        $key = 'kb/'.Str::uuid().'.'.$kind;
        $stream = fopen($path, 'rb');
        try {
            Storage::disk(config('documents.disk'))->writeStream($key, $stream);
        } finally {
            is_resource($stream) && fclose($stream);
        }

        return $key;
    }
}
