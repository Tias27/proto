<?php

namespace App\Services\Extraction;

use App\Enums\ReportStatus;
use App\Events\ExtractionCompleted;
use App\Models\ExtractionResult;
use App\Models\Finding;
use App\Models\FindingImage;
use App\Models\Report;
use App\Models\ReportRevision;
use App\Models\TemplateProfile;
use App\Services\Workflow\InvalidTransition;
use App\Services\Workflow\ReportWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * DESIGN 5.2: pipeline ekstraksi satu revisi.
 * QUEUED -> EXTRACTING -> (VALIDATING | FAILED). Hasil disimpan sebagai JSON skema versi 1 (DOC-11)
 * dan baris findings/finding_images, sehingga dapat dibaca ulang tanpa memproses dokumen lagi (FR-EXT-06).
 */
class ExtractionPipeline
{
    public const SCHEMA_VERSION = 1;

    public function __construct(
        private readonly DocxParser $docx,
        private readonly PdfParser $pdf,
        private readonly DocumentConverter $converter,
        private readonly Ocr $ocr,
        private readonly ReportWorkflow $workflow,
    ) {}

    /** Jalankan untuk revisi terbaru laporan. Tidak melempar exception: kegagalan menjadi status FAILED. */
    public function run(ReportRevision $revision): void
    {
        $report = $revision->report;
        $images = new ImageStore($revision->id);
        $tmp = new TempDir;
        $convertedKey = null;

        try {
            $this->workflow->transition($report, ReportStatus::Extracting,
                action: 'extraction.started',
                guard: function (Report $locked) use ($revision) {
                    if ($locked->current_revision_id !== $revision->id) {
                        throw new InvalidTransition($locked->status, ReportStatus::Extracting, 'Revisi bukan revisi terbaru.');
                    }
                },
            );
            // FR-EXT-06: hasil ekstraksi revisi yang sudah ada dipakai ulang (mis. proses ulang setelah validasi gagal).
            if ($revision->extraction()->exists()) {
                $this->reuse($revision, $report);

                return;
            }
            // Diperiksa sebelum dokumen diproses agar tidak ada kerja OCR yang terbuang.
            $profile = TemplateProfile::active();
            if (! $profile) {
                throw new ExtractionFailed('ERR-04', 'Tidak ada profil template aktif.');
            }
            $this->progress($revision, 'extracting', 'text');

            [$doc, $convertedKey] = $this->parse($revision, $images, $tmp);
            $this->ocrImages($revision, $doc, $images);

            $this->progress($revision, 'extracting', 'segmentation');
            $segments = (new Segmenter($profile->config))->segment($doc->blocks);

            $this->persist($revision, $report, $doc, $segments, $profile, $convertedKey);
        } catch (InvalidTransition $e) {
            // Laporan sudah tidak QUEUED atau revisi sudah diganti: job usang, tidak ada yang diubah.
            Log::info('Ekstraksi dilewati.', ['revision_id' => $revision->id, 'reason' => $e->getMessage()]);
            $images->discard();
        } catch (ExtractionFailed $e) {
            $images->discard();
            $this->deleteConverted($convertedKey);
            $this->fail($revision, $report, $e->errorCode, $e->getMessage(), $e->detail);
        } catch (Throwable $e) {
            $images->discard();
            $this->deleteConverted($convertedKey);
            // ERR-13: detail hanya di log internal, tanpa isi laporan.
            Log::error('Ekstraksi gagal tak terduga.', ['revision_id' => $revision->id, 'exception' => $e::class,
                'at' => basename($e->getFile()).':'.$e->getLine(), 'message' => mb_substr($e->getMessage(), 0, 300)]);
            $this->fail($revision, $report, 'ERR-13', ExtractionFailed::MESSAGES['ERR-13'], $e::class);
        } finally {
            $tmp->cleanup();
        }
    }

    /** @return array{0: ExtractedDocument, 1: ?string} */
    private function parse(ReportRevision $revision, ImageStore $images, TempDir $tmp): array
    {
        $file = $revision->file;
        $disk = Storage::disk(config('documents.disk'));
        if (! $file || ! $file->storage_key || ! $disk->exists($file->storage_key)) {
            throw new ExtractionFailed('ERR-11', 'File revisi tidak ada di storage.');
        }
        // Salin ke folder kerja agar alat CLI tidak menyentuh file asli.
        $source = $tmp->file('source.'.$file->kind);
        copy($disk->path($file->storage_key), $source);
        $convertedKey = null;

        if ($file->kind === 'pdf') {
            $doc = $this->pdf->parse($source, $images, $tmp, fn ($stage, $done, $total) => $this->progress($revision, 'extracting', $stage, $done, $total));
        } else {
            $path = $source;
            if ($file->kind === 'doc') {
                $this->progress($revision, 'extracting', 'converting');
                $path = $this->converter->convert($source, 'docx', $tmp->path);
                $convertedKey = 'converted/'.$revision->id.'/'.Str::uuid().'.docx';
                $disk->put($convertedKey, (string) file_get_contents($path));
            }
            $this->progress($revision, 'extracting', 'text');
            $doc = $this->docx->parse($path, $images, $file->kind);
            if ($doc->pageCount !== null && $doc->pageCount > config('documents.max_pages')) {
                throw ExtractionFailed::tooLarge("{$doc->pageCount} halaman", 'Dokumen melebihi batas '.config('documents.max_pages').' halaman.');
            }
        }

        if (! array_filter($doc->blocks, fn ($b) => in_array($b['type'], ['heading', 'paragraph', 'table'], true))) {
            throw ExtractionFailed::unreadable('Tidak ada teks yang dapat dibaca.');
        }

        return [$doc, $convertedKey];
    }

    /** DOC-07: OCR gambar bukti satu per satu. Gagal pada satu gambar hanya menjadi peringatan. */
    private function ocrImages(ReportRevision $revision, ExtractedDocument $doc, ImageStore $images): void
    {
        $targets = array_keys(array_filter($doc->blocks, fn ($b) => $b['type'] === 'image' && ImageStore::ocrable($b['mime'])));
        $total = count($targets);
        foreach ($targets as $n => $index) {
            $this->progress($revision, 'extracting', 'images', $n, $total);
            $block = &$doc->blocks[$index];
            try {
                $result = $this->ocr->read($images->absolutePath($block['storage_key']));
                $block['ocr_text'] = $result['text'];
                $block['ocr_confidence'] = $result['confidence'];
                $block['ocr_words'] = $result['words'];
            } catch (ExtractionFailed $e) {
                if ($e->errorCode === 'ERR-04') {
                    throw $e;
                }
                $doc->warn('DOC-07', 'Teks pada gambar bukti tidak dapat dibaca dengan OCR.', $block['id']);
            }
            unset($block);
        }
        foreach ($doc->blocks as $b) {
            if ($b['type'] === 'image' && ! ImageStore::ocrable($b['mime'])) {
                $doc->warn('DOC-07', 'Format gambar tidak didukung OCR ('.$b['mime'].').', $b['id']);
            }
        }
    }

    private function persist(ReportRevision $revision, Report $report, ExtractedDocument $doc, array $segments, TemplateProfile $profile, ?string $convertedKey): void
    {
        $warnings = array_merge($doc->warnings, $segments['warnings']);
        $payload = $this->payload($doc, $segments, $profile, $warnings);

        DB::transaction(function () use ($revision, $report, $doc, $segments, $profile, $convertedKey, $warnings, $payload) {
            ExtractionResult::create([
                'revision_id' => $revision->id,
                'schema_version' => self::SCHEMA_VERSION,
                'template_profile_id' => $profile->id,
                'status' => 'completed',
                'payload' => $payload,
                'warnings' => $warnings,
                'finding_count' => count($segments['findings']),
                'unmatched_count' => $segments['unmatched'],
            ]);

            $ids = [];
            foreach ($segments['findings'] as $f) {
                $ids[$f['ref']] = Finding::create([
                    'revision_id' => $revision->id,
                    'ordinal' => $f['ordinal'],
                    'ref' => $f['ref'],
                    'title' => self::cut($f['title'], 500),
                    'description' => $f['description'],
                    'cvss_score_raw' => $f['cvss_score_raw'],
                    'cvss_score' => $f['cvss_score'],
                    'cvss_vector' => self::cut($f['cvss_vector'], 255),
                    'severity' => $f['severity'],
                    'asset_type' => self::cut($f['asset_type'], 100),
                    'base_url' => $f['base_url'],
                    'endpoint' => $f['endpoint'],
                    'affected_resources' => $f['affected_resources'],
                    'standards' => $f['standards'],
                    'recommendation' => $f['recommendation'],
                    'evidence_text' => $f['evidence_text'],
                    'risk' => $f['risk'],
                    'raw_text' => $f['raw_text'],
                    'fields' => $f['fields'],
                    'template_match' => $f['template_match'],
                    'warnings' => $f['warnings'] ?: null,
                ])->id;
            }

            foreach ($doc->images() as $img) {
                $link = $segments['image_links'][$img['id']] ?? null;
                FindingImage::create([
                    'revision_id' => $revision->id,
                    'finding_id' => $link && $link['finding'] ? ($ids[$link['finding']] ?? null) : null,
                    'image_ref' => $img['id'],
                    'storage_key' => $img['storage_key'],
                    'mime' => $img['mime'],
                    'width' => $img['width'],
                    'height' => $img['height'],
                    'page' => $img['page'] ?? null,
                    'order_no' => $img['order'],
                    'ocr_text' => $img['ocr_text'] ?? null,
                    'ocr_confidence' => $img['ocr_confidence'] ?? null,
                    'ocr_words' => $img['ocr_words'] ?? null,
                    'link_confidence' => $link['confidence'] ?? null,
                    'field_key' => $link['field'] ?? null,
                ]);
            }

            if ($convertedKey) {
                $revision->file->forceFill(['converted_storage_key' => $convertedKey])->save();
            }
            if ($doc->pageCount !== null) {
                $revision->file->forceFill(['page_count' => $doc->pageCount])->save();
            }
            $revision->forceFill(['processing_status' => 'validating', 'processing_stage' => null, 'progress_done' => 0, 'progress_total' => 0,
                'failure_code' => null, 'failure_message' => null])->save();

            $this->workflow->transition($report, ReportStatus::Validating, action: 'extraction.completed', auditExtra: [
                'revision_no' => $revision->revision_no,
                'findings' => count($segments['findings']),
                'unmatched' => $segments['unmatched'],
                'images' => count($doc->images()),
                'warnings' => count($warnings),
                'template_profile' => $profile->name.' v'.$profile->version,
            ]);
        });

        ExtractionCompleted::dispatch($revision->id);
    }

    private function reuse(ReportRevision $revision, Report $report): void
    {
        DB::transaction(function () use ($revision, $report) {
            $revision->forceFill(['processing_status' => 'validating', 'processing_stage' => null, 'failure_code' => null, 'failure_message' => null])->save();
            $this->workflow->transition($report, ReportStatus::Validating, action: 'extraction.reused', auditExtra: ['revision_no' => $revision->revision_no]);
        });
        ExtractionCompleted::dispatch($revision->id);
    }

    /** DOC-11 / DESIGN 5.3: skema keluaran versi 1. */
    private function payload(ExtractedDocument $doc, array $segments, TemplateProfile $profile, array $warnings): array
    {
        // Id section mengikuti urutan heading, sama dengan penomoran di Segmenter.
        $sectionOf = [];
        $headings = 0;
        $section = null;
        foreach ($doc->blocks as $b) {
            if ($b['type'] === 'heading') {
                $section = 's'.(++$headings);
            }
            $sectionOf[$b['order']] = $section;
        }

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'meta' => [
                'source_format' => $doc->sourceFormat,
                'page_count' => $doc->pageCount,
                'template_profile' => ['id' => $profile->id, 'name' => $profile->name, 'version' => $profile->version, 'is_dummy' => $profile->is_dummy],
                'warnings' => $warnings,
            ],
            'sections' => $segments['sections'],
            'tables' => array_values(array_map(fn ($b) => [
                'id' => $b['id'], 'section_id' => $sectionOf[$b['order']] ?? null, 'page' => $b['page'] ?? null, 'order' => $b['order'],
                'rows' => $b['rows'], 'merged' => $b['merged'] ?? [], 'confidence' => $b['confidence'],
            ], array_filter($doc->blocks, fn ($b) => $b['type'] === 'table'))),
            'images' => array_map(fn ($b) => [
                'id' => $b['id'], 'section_id' => $sectionOf[$b['order']] ?? null, 'page' => $b['page'] ?? null, 'order' => $b['order'],
                'mime' => $b['mime'], 'width' => $b['width'], 'height' => $b['height'],
                'ocr_text' => $b['ocr_text'] ?? null, 'ocr_confidence' => $b['ocr_confidence'] ?? null,
                'linked_finding' => $segments['image_links'][$b['id']]['finding'] ?? null,
                'link_confidence' => $segments['image_links'][$b['id']]['confidence'] ?? null,
                'field' => $segments['image_links'][$b['id']]['field'] ?? null,
            ], $doc->images()),
            'finding_candidates' => array_map(fn ($f) => [
                'id' => $f['ref'], 'title' => $f['title'], 'page' => $f['page'], 'template_match' => $f['template_match'],
                'section_ids' => $f['section_ids'], 'image_ids' => $f['image_ids'], 'table_ids' => $f['table_ids'],
                'fields' => array_map(fn ($v) => $v['present'], $f['fields']),
                'warnings' => $f['warnings'],
            ], $segments['findings']),
            // Blok mentah: dasar pratinjau segmentasi ulang dengan profil lain tanpa memproses dokumen lagi.
            'blocks' => array_map(fn ($b) => array_diff_key($b, ['storage_key' => 1, 'ocr_words' => 1, 'size' => 1]), $doc->blocks),
        ];
    }

    private function fail(ReportRevision $revision, Report $report, string $code, string $message, string $detail = ''): void
    {
        Log::warning('Ekstraksi gagal.', ['revision_id' => $revision->id, 'code' => $code, 'detail' => mb_substr($detail, 0, 300)]);
        try {
            DB::transaction(function () use ($revision, $report, $code, $message) {
                $revision->forceFill(['processing_status' => 'failed', 'processing_stage' => null, 'progress_done' => 0, 'progress_total' => 0,
                    'failure_code' => $code, 'failure_message' => mb_substr($message, 0, 255)])->save();
                $this->workflow->transition($report, ReportStatus::Failed, action: 'extraction.failed', auditExtra: ['code' => $code]);
            });
        } catch (Throwable $e) {
            Log::error('Status FAILED tidak dapat disimpan.', ['revision_id' => $revision->id, 'exception' => $e::class]);
        }
    }

    private function progress(ReportRevision $revision, string $status, string $stage, int $done = 0, int $total = 0): void
    {
        // Lewat model agar atribut di memori tetap sinkron untuk penyimpanan status akhir.
        $revision->forceFill([
            'processing_status' => $status, 'processing_stage' => $stage, 'progress_done' => $done, 'progress_total' => $total,
        ])->save();
    }

    private function deleteConverted(?string $key): void
    {
        if ($key) {
            Storage::disk(config('documents.disk'))->delete($key);
        }
    }

    private static function cut(?string $value, int $max): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $max);
    }
}
