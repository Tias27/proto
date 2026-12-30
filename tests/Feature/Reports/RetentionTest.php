<?php

namespace Tests\Feature\Reports;

use App\Enums\ReportStatus;
use App\Models\AuditLog;
use App\Models\FindingImage;
use App\Models\Report;
use App\Models\ReportRevision;
use App\Models\Setting;
use App\Models\User;
use App\Services\Retention\RetentionPurger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsReports;
use Tests\TestCase;

/** FR-RET-01, FR-RET-02: penghapusan file sesuai masa simpan. */
class RetentionTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->pentester()->create();
    }

    /** Laporan dengan satu revisi, file asli, dan satu gambar (asli dan sensor), dibuat $daysAgo hari lalu. */
    private function reportWithFiles(int $daysAgo, string $processing = 'completed'): array
    {
        $report = $this->makeReport($this->owner, ReportStatus::Approved, ['status_source' => 'ai']);
        $revision = $report->currentRevision;
        $revision->forceFill(['processing_status' => $processing])->saveQuietly();
        $file = $revision->file;
        $file->forceFill(['converted_storage_key' => 'converted/'.$file->id.'.pdf', 'created_at' => now()->subDays($daysAgo)])->saveQuietly();
        Storage::disk('local')->put($file->converted_storage_key, 'pdf');
        Storage::disk('local')->put("images/{$revision->id}.png", 'png');
        Storage::disk('local')->put("images/{$revision->id}-s.png", 'png');
        $image = FindingImage::create(['revision_id' => $revision->id, 'image_ref' => 'img1', 'storage_key' => "images/{$revision->id}.png",
            'sanitized_storage_key' => "images/{$revision->id}-s.png", 'mime' => 'image/png', 'sensor_status' => 'redacted']);
        $image->forceFill(['created_at' => now()->subDays($daysAgo)])->saveQuietly();

        return [$report, $revision, $file->refresh(), $image->refresh()];
    }

    public function test_nothing_is_deleted_while_durations_are_not_set(): void
    {
        [, , $file, $image] = $this->reportWithFiles(400);

        $this->assertSame(['report_files' => 0, 'images' => 0], app(RetentionPurger::class)->purge());
        Storage::disk('local')->assertExists([$file->storage_key, $image->storage_key]);
        $this->artisan('retention:purge')->expectsOutput('File laporan: belum ditetapkan, tidak dihapus')->assertSuccessful();
    }

    public function test_expired_files_are_deleted_marked_and_audited(): void
    {
        config(['retention.report_files_days' => 30, 'retention.extracted_images_days' => 30, 'retention.validation_results_days' => 90]);
        [$old, $oldRev, $oldFile, $oldImage] = $this->reportWithFiles(45);
        [, , $newFile, $newImage] = $this->reportWithFiles(5);
        [, , $busyFile] = $this->reportWithFiles(45, 'validating');

        $this->artisan('retention:purge')
            ->expectsOutput('Hasil validasi tidak dihapus: cara penanganannya (simpan atau anonimkan) belum diputuskan (FR-RET-02, T-05).')
            ->expectsOutput('1 file laporan dan 1 gambar dihapus.')
            ->assertSuccessful();

        Storage::disk('local')->assertMissing([$oldFile->storage_key, $oldFile->converted_storage_key, $oldImage->storage_key, $oldImage->sanitized_storage_key]);
        $this->assertNotNull($oldFile->refresh()->purged_at);
        $this->assertNotNull($oldImage->refresh()->purged_at);
        Storage::disk('local')->assertExists([$newFile->storage_key, $newImage->storage_key, $busyFile->storage_key]);
        $this->assertNull($busyFile->refresh()->purged_at, 'revisi yang sedang diproses dilewati');

        $fileLog = AuditLog::where('action', 'retention.file_purged')->sole();
        $this->assertSame([$old->id, 1, 30], [$fileLog->report_id, $fileLog->after['revision_no'], $fileLog->after['retention_days']]);
        $imageLog = AuditLog::where('action', 'retention.images_purged')->sole();
        $this->assertSame([$old->id, 1], [$imageLog->report_id, $imageLog->after['images']]);

        // Metadata tetap ada; menjalankan ulang tidak menghapus apa pun lagi.
        $this->assertTrue(ReportRevision::whereKey($oldRev->id)->exists());
        $this->assertSame(['report_files' => 0, 'images' => 0], app(RetentionPurger::class)->purge());
    }

    public function test_dry_run_only_counts(): void
    {
        config(['retention.report_files_days' => 30]);
        [, , $file] = $this->reportWithFiles(45);

        $this->artisan('retention:purge', ['--dry-run' => true])->expectsOutput('1 file laporan dan 0 gambar akan dihapus.')->assertSuccessful();
        Storage::disk('local')->assertExists($file->storage_key);
        $this->assertNull($file->refresh()->purged_at);
        $this->assertSame(0, AuditLog::where('action', 'like', 'retention.%')->count());
    }

    public function test_setting_overrides_config(): void
    {
        config(['retention.report_files_days' => 365]);
        Setting::create(['key' => 'retention.report_files_days', 'value' => ['v' => 10]]);
        $this->reportWithFiles(20);

        $this->assertSame(10, app(RetentionPurger::class)->durations()['report_files_days']);
        $this->assertSame(1, app(RetentionPurger::class)->purge(dryRun: true)['report_files']);
    }

    public function test_purged_files_are_not_served_and_pages_say_so(): void
    {
        config(['retention.report_files_days' => 30, 'retention.extracted_images_days' => 30]);
        /** @var Report $report */
        [$report, $revision, , $image] = $this->reportWithFiles(45);
        app(RetentionPurger::class)->purge();

        $this->actingAs($this->owner)->get(route('revisions.files.original', $revision))
            ->assertRedirect(route('reports.show', $report))
            ->assertSessionHas('error', 'File asli revisi ini sudah tidak tersedia sesuai kebijakan retensi.');
        $this->actingAs($this->owner)->get(route('revisions.images.show', [$revision, $image, 'original']))->assertNotFound();
        $this->actingAs($this->owner)->get(route('reports.show', $report))->assertDontSee('Unduh file asli');
        $this->actingAs($this->owner)->get(route('reports.revisions.show', [$report, $revision]))
            ->assertSee('Gambar sudah dihapus sesuai masa simpan.')
            ->assertDontSee(route('revisions.images.show', [$revision, $image, 'original']));
    }
}
