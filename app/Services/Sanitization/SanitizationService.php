<?php

namespace App\Services\Sanitization;

use App\Models\FindingImage;
use App\Models\ReportRevision;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * DESIGN 16.4, FR-SAN-01 sampai FR-SAN-03, BR-14: sensor satu revisi sebelum data dikirim ke AI.
 * Menghasilkan data minimal per finding yang sudah disensor (SEC-08). Pemetaan token dan gambar tersensor disimpan;
 * teks tersensor dibentuk ulang setiap kali dengan token yang sama, sehingga pemanggilan ulang aman.
 * Kegagalan apa pun menjadi SanitizationFailed: pemanggil wajib menghentikan pengiriman ke AI (ERR-12).
 */
class SanitizationService
{
    /** Field finding yang dikirim ke AI (DESIGN 7.3). `raw_text` tidak dikirim. */
    public const FINDING_FIELDS = ['title', 'description', 'cvss_score_raw', 'cvss_vector', 'severity', 'asset_type', 'base_url',
        'endpoint', 'affected_resources', 'standards', 'recommendation', 'evidence_text', 'risk'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{findings: array<int, array<string, mixed>>, stats: array<string, mixed>}
     */
    public function run(ReportRevision $revision): array
    {
        $detector = new SensitiveDetector;
        $vault = new TokenVault($revision);
        $text = new TextSanitizer($detector, $vault);
        $redactor = new ImageRedactor($detector);
        $disk = Storage::disk(config('documents.disk'));
        $written = [];

        try {
            $images = $revision->images()->orderBy('order_no')->get();
            $updates = [];
            foreach ($images as $image) {
                if ($this->alreadyDone($image)) {
                    continue;
                }
                $result = $redactor->redact($image);
                if ($result['sanitized_key']) {
                    $written[] = $result['sanitized_key'];
                }
                $updates[$image->id] = $result;
            }

            $findings = [];
            foreach ($revision->findings()->orderBy('ordinal')->get() as $finding) {
                $data = ['id' => $finding->id, 'ref' => $finding->ref, 'ordinal' => $finding->ordinal];
                foreach (self::FINDING_FIELDS as $field) {
                    $data[$field] = $text->sanitize($finding->{$field} === null ? null : (string) $finding->{$field});
                }
                $data['images'] = [];
                $data['images_unverified'] = 0;
                foreach ($images->where('finding_id', $finding->id) as $image) {
                    $status = $updates[$image->id]['status'] ?? $image->sensor_status;
                    if ($status === 'skipped') {
                        // Keputusan pengguna: gambar tidak dikirim, finding ditandai perlu review manusia (AIV-12).
                        $data['images_unverified']++;

                        continue;
                    }
                    $data['images'][] = [
                        'id' => $image->id, 'ref' => $image->image_ref, 'field' => $image->field_key,
                        'sanitized_key' => $updates[$image->id]['sanitized_key'] ?? $image->sanitized_storage_key,
                        'ocr_text' => $text->sanitize($image->ocr_text, true),
                        'ocr_confidence' => $image->ocr_confidence,
                        'link_confidence' => $image->link_confidence,
                    ];
                }
                $findings[$finding->id] = $data;
            }

            $stats = DB::transaction(function () use ($revision, $vault, $images, $updates) {
                $newTokens = $vault->persist();
                foreach ($updates as $id => $r) {
                    FindingImage::whereKey($id)->update([
                        'sensor_status' => $r['status'], 'redacted_boxes' => $r['boxes'],
                        'sanitized_storage_key' => $r['sanitized_key'], 'sensor_note' => $r['reason'],
                    ]);
                }
                $statuses = $images->mapWithKeys(fn ($i) => [$i->id => $updates[$i->id]['status'] ?? $i->sensor_status])->countBy()->all();
                $stats = ['tokens' => $vault->stats(), 'new_tokens' => $newTokens, 'images' => $statuses,
                    'redacted_boxes' => array_sum(array_column($updates, 'boxes'))];
                if ($updates || $newTokens) {
                    $this->audit->log('sanitization.completed', $revision, after: $stats, reportId: $revision->report_id);
                }

                return $stats;
            });
        } catch (Throwable $e) {
            $disk->delete($written);
            throw $e instanceof SanitizationFailed ? $e : new SanitizationFailed($e::class.' di '.basename($e->getFile()).':'.$e->getLine(), 0, $e);
        }

        return ['findings' => $findings, 'stats' => $stats];
    }

    /** Pemetaan token revisi untuk mengembalikan nilai asli di sisi aplikasi (FR-SAN-01). */
    public function vault(ReportRevision $revision): TokenVault
    {
        return new TokenVault($revision);
    }

    private function alreadyDone(FindingImage $image): bool
    {
        return match ($image->sensor_status) {
            'skipped' => true,
            'clean', 'redacted' => $image->sanitized_storage_key && Storage::disk(config('documents.disk'))->exists($image->sanitized_storage_key),
            default => false,
        };
    }
}
