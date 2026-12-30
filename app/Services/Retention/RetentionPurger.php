<?php

namespace App\Services\Retention;

use App\Models\FindingImage;
use App\Models\ReportFile;
use App\Models\Setting;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * FR-RET-01, FR-RET-02: penghapusan file yang melewati masa simpan.
 *
 * - File laporan (asli dan hasil konversi) dan gambar hasil ekstraksi dihapus dari disk, barisnya ditandai purged_at,
 *   dan setiap penghapusan dicatat di audit log. Metadata tetap disimpan.
 * - Revisi yang masih diproses dilewati agar pipeline tidak kehilangan file di tengah jalan.
 * - Hasil validasi tidak dihapus: PRD FR-RET-02 menyatakan disimpan atau dianonimkan sesuai keputusan yang masih TBD (T-05).
 * - Durasi null berarti belum ditetapkan, dan kategori itu tidak dihapus.
 */
class RetentionPurger
{
    public const CATEGORIES = [
        'report_files_days' => 'File laporan',
        'extracted_images_days' => 'Gambar hasil ekstraksi',
        'validation_results_days' => 'Hasil validasi',
    ];

    /** Revisi dengan status ini sedang diproses. */
    private const PROCESSING = ['queued', 'extracting', 'validating'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Durasi efektif per kategori (hari): setting retention.* bila ada, selain itu config/retention.php.
     *
     * @return array<string, ?int>
     */
    public function durations(): array
    {
        $out = [];
        foreach (array_keys(self::CATEGORIES) as $key) {
            $value = Setting::get('retention.'.$key, config('retention.'.$key));
            $out[$key] = $value === null || $value === '' ? null : max(1, (int) $value);
        }

        return $out;
    }

    /**
     * @return array{report_files: int, images: int}
     */
    public function purge(bool $dryRun = false, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $days = $this->durations();
        $counts = ['report_files' => 0, 'images' => 0];

        if ($days['report_files_days']) {
            $query = $this->expired(ReportFile::query(), $now->copy()->subDays($days['report_files_days']));
            $counts['report_files'] = $dryRun ? $query->count() : $this->purgeFiles($query, $days['report_files_days']);
        }
        if ($days['extracted_images_days']) {
            $query = $this->expired(FindingImage::query(), $now->copy()->subDays($days['extracted_images_days']));
            $counts['images'] = $dryRun ? $query->count() : $this->purgeImages($query, $days['extracted_images_days']);
        }

        return $counts;
    }

    private function expired(Builder $query, CarbonInterface $cutoff): Builder
    {
        return $query->whereNull('purged_at')->where('created_at', '<', $cutoff)
            ->whereHas('revision', fn ($q) => $q->whereNotIn('processing_status', self::PROCESSING));
    }

    private function purgeFiles(Builder $query, int $days): int
    {
        $disk = Storage::disk(config('documents.disk'));
        $n = 0;
        $query->with('revision:id,report_id,revision_no')->chunkById(100, function ($files) use ($disk, $days, &$n) {
            foreach ($files as $file) {
                $disk->delete(array_values(array_filter([$file->storage_key, $file->converted_storage_key])));
                $file->forceFill(['purged_at' => now()])->save();
                $this->audit->log('retention.file_purged', $file,
                    after: ['revision_no' => $file->revision?->revision_no, 'retention_days' => $days], reportId: $file->revision?->report_id);
                $n++;
            }
        });

        return $n;
    }

    /** Gambar dicatat per revisi (satu entri audit berisi jumlah gambar) agar log tidak dibanjiri. */
    private function purgeImages(Builder $query, int $days): int
    {
        $disk = Storage::disk(config('documents.disk'));
        $n = 0;
        $query->with('revision:id,report_id,revision_no')->orderBy('revision_id')->get()->groupBy('revision_id')
            ->each(function ($images) use ($disk, $days, &$n) {
                foreach ($images as $image) {
                    $disk->delete(array_values(array_filter([$image->storage_key, $image->sanitized_storage_key])));
                    $image->forceFill(['purged_at' => now()])->save();
                }
                $revision = $images->first()->revision;
                $this->audit->log('retention.images_purged', $revision,
                    after: ['revision_no' => $revision?->revision_no, 'images' => $images->count(), 'retention_days' => $days], reportId: $revision?->report_id);
                $n += $images->count();
            });

        return $n;
    }
}
