<?php

namespace Tests\Feature\Extraction;

use App\Enums\ReportStatus;
use App\Events\ExtractionCompleted;
use App\Jobs\ExtractReportJob;
use App\Models\ExtractionResult;
use App\Models\Finding;
use App\Models\FindingImage;
use App\Models\Report;
use App\Models\TemplateProfile;
use App\Models\User;
use App\Services\Extraction\TemplateConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsReports;
use Tests\Support\DummyFixtures;
use Tests\TestCase;

/**
 * DESIGN 5.2 dan 5.3: unggah -> job ekstraksi (queue sync) -> VALIDATING atau FAILED.
 * Memakai laporan dummy nyata dan alat CLI sungguhan (DOC-01 sampai DOC-12, FR-EXT-01 sampai FR-EXT-07).
 */
class ExtractionPipelineTest extends TestCase
{
    use BuildsReports, DummyFixtures, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Event::fake([ExtractionCompleted::class]);
        $this->owner = User::factory()->pentester()->create();
    }

    private function upload(string $file): Report
    {
        $this->actingAs($this->owner)->postJson('/reports', [
            'project_name' => 'Dummy', 'project_code' => 'DUM-1', 'file' => $this->dummyUpload($file),
        ])->assertCreated();

        return Report::latest('id')->firstOrFail();
    }

    public function test_complete_docx_is_extracted_into_findings(): void
    {
        $this->activeTemplate();
        $report = $this->upload('dummy-lengkap-heading.docx');

        $this->assertSame(ReportStatus::Validating, $report->status);
        $revision = $report->currentRevision;
        $this->assertSame('validating', $revision->processing_status);

        $extraction = $revision->extraction;
        $this->assertSame(1, $extraction->schema_version);
        $this->assertSame(5, $extraction->finding_count);
        $this->assertSame(0, $extraction->unmatched_count);
        foreach (['meta', 'sections', 'tables', 'images', 'finding_candidates', 'blocks'] as $key) {
            $this->assertArrayHasKey($key, $extraction->payload);
        }
        $this->assertTrue($extraction->payload['meta']['template_profile']['is_dummy']);

        $findings = $revision->findings()->orderBy('ordinal')->get();
        $this->assertCount(5, $findings);
        $this->assertTrue($findings->every->template_match);
        $sqli = $findings->first();
        $this->assertSame('9.8', (string) (float) $sqli->cvss_score);
        $this->assertSame('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', $sqli->cvss_vector);
        $this->assertNotNull($sqli->base_url);
        $this->assertNotNull($sqli->endpoint);
        $this->assertStringContainsString('CWE-89', $sqli->standards);

        // Gambar bukti tersimpan privat, terhubung ke finding, dan dibaca OCR (DOC-06, DOC-07).
        $images = $revision->images;
        $this->assertCount(5, $images);
        $this->assertSame(5, $images->whereNotNull('finding_id')->count());
        $this->assertSame(['high'], $images->pluck('link_confidence')->unique()->values()->all());
        $first = $images->firstWhere('finding_id', $sqli->id);
        Storage::disk('local')->assertExists($first->storage_key);
        $this->assertStringContainsString('DATA DUMMY', $first->ocr_text);
        $this->assertGreaterThan(50, $first->ocr_confidence);

        $this->assertDatabaseHas('audit_logs', ['action' => 'extraction.completed', 'report_id' => $report->id]);
        Event::assertDispatched(ExtractionCompleted::class, fn ($e) => $e->revisionId === $revision->id);
    }

    public function test_problematic_report_marks_findings_that_do_not_match_template(): void
    {
        $this->activeTemplate();
        $report = $this->upload('dummy-bermasalah-tabel.docx');

        $revision = $report->currentRevision;
        $this->assertSame(1, $revision->extraction->unmatched_count);
        $unmatched = $revision->findings()->where('template_match', false)->firstOrFail();
        $this->assertStringContainsString('Risiko', json_encode($unmatched->warnings));
        $this->assertTrue(collect($revision->extraction->warnings)->contains('code', 'FR-EXT-07'));

        // Finding tanpa gambar bukti dan finding tanpa endpoint tetap tersimpan apa adanya.
        $withoutImage = $revision->findings->filter(fn ($f) => $f->images()->doesntExist());
        $this->assertCount(1, $withoutImage);
        $this->assertSame(1, $revision->findings()->whereNull('endpoint')->count());

        $this->actingAs($this->owner)->get("/reports/{$report->id}/revisions/{$revision->id}")
            ->assertOk()->assertSee('Sebagian finding tidak cocok dengan template')->assertSee('tidak cocok dengan template');
        $this->actingAs($this->owner)->get("/reports/{$report->id}")->assertSee('1 tidak cocok template');
    }

    public function test_pdf_is_extracted_with_page_count(): void
    {
        $this->activeTemplate();
        $report = $this->upload('dummy-lengkap-heading.pdf');

        $revision = $report->currentRevision;
        $this->assertSame(ReportStatus::Validating, $report->status);
        $this->assertSame(5, $revision->extraction->finding_count);
        $this->assertSame(0, $revision->extraction->unmatched_count);
        $this->assertGreaterThan(0, $revision->file->page_count);
        $this->assertSame(5, $revision->images()->whereNotNull('finding_id')->count());
        $this->assertNotNull($revision->images()->first()->page);
    }

    public function test_scanned_pdf_is_read_with_ocr_and_warned(): void
    {
        $this->activeTemplate();
        $report = $this->upload('dummy-scan.pdf');

        $revision = $report->currentRevision;
        $this->assertSame(ReportStatus::Validating, $report->status);
        $this->assertGreaterThanOrEqual(1, $revision->extraction->finding_count);
        // DOC-05: halaman hasil scan dibaca dengan OCR dan diberi peringatan.
        $this->assertTrue(collect($revision->extraction->warnings)->contains('code', 'DOC-05'));
        $ocrBlocks = array_filter($revision->extraction->payload['blocks'], fn ($b) => ($b['source'] ?? null) === 'ocr');
        $this->assertNotEmpty($ocrBlocks);
        $this->assertStringContainsString('DUMMY', implode(' ', array_column($ocrBlocks, 'text')));
    }

    public function test_doc_is_converted_then_extracted(): void
    {
        $this->activeTemplate();
        $report = $this->upload('dummy-lengkap-heading.doc');

        $revision = $report->currentRevision;
        $this->assertSame(ReportStatus::Validating, $report->status);
        $this->assertSame(5, $revision->extraction->finding_count);
        $this->assertNotNull($revision->file->converted_storage_key);
        Storage::disk('local')->assertExists($revision->file->converted_storage_key);
    }

    public function test_no_active_template_fails_with_err04_and_leaves_no_images(): void
    {
        $report = $this->upload('dummy-lengkap-heading.docx');

        $this->assertSame(ReportStatus::Failed, $report->status);
        $revision = $report->currentRevision;
        $this->assertSame('ERR-04', $revision->failure_code);
        $this->assertSame('Pemrosesan belum tersedia. Hubungi Admin.', $revision->failure_message);
        $this->assertNull($revision->processing_stage);
        $this->assertSame(0, FindingImage::count());
        $this->assertSame([], Storage::disk('local')->allFiles('images'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'extraction.failed', 'report_id' => $report->id]);
        Event::assertNotDispatched(ExtractionCompleted::class);

        $this->actingAs($this->owner)->getJson("/reports/{$report->id}/status.json")->assertJsonPath('data.status', 'FAILED');
    }

    public function test_missing_storage_file_fails_with_err11(): void
    {
        $this->activeTemplate();
        $report = $this->makeReport($this->owner);
        Storage::disk('local')->delete($report->currentRevision->file->storage_key);

        ExtractReportJob::dispatchSync($report->current_revision_id);

        $this->assertSame(ReportStatus::Failed, $report->refresh()->status);
        $this->assertSame('ERR-11', $report->currentRevision->failure_code);
    }

    public function test_unreadable_pdf_fails_with_err02(): void
    {
        $this->activeTemplate();
        // Tanda tangan PDF valid tetapi isinya rusak: lolos pemeriksaan upload, gagal saat diproses (DOC-10).
        $report = $this->makeReport($this->owner);

        ExtractReportJob::dispatchSync($report->current_revision_id);

        $this->assertSame(ReportStatus::Failed, $report->refresh()->status);
        $this->assertSame('ERR-02', $report->currentRevision->failure_code);
        $this->assertStringNotContainsString('pdfinfo', $report->currentRevision->failure_message);
    }

    public function test_stale_job_does_nothing(): void
    {
        $this->activeTemplate();
        $report = $this->makeReport($this->owner, ReportStatus::PendingReview);

        ExtractReportJob::dispatchSync($report->current_revision_id);

        $this->assertSame(ReportStatus::PendingReview, $report->refresh()->status);
        $this->assertSame(0, ExtractionResult::count());
    }

    public function test_job_for_superseded_revision_does_nothing(): void
    {
        $this->activeTemplate();
        $report = $this->makeReport($this->owner);
        $old = $report->current_revision_id;
        $this->addRevision($report->refresh(), $this->owner);

        ExtractReportJob::dispatchSync($old);

        $this->assertSame(ReportStatus::Queued, $report->refresh()->status);
        $this->assertSame(0, ExtractionResult::count());
    }

    public function test_existing_extraction_is_reused_without_parsing_again(): void
    {
        $this->activeTemplate();
        $report = $this->upload('dummy-lengkap-heading.docx');
        $revision = $report->currentRevision;
        $findingIds = Finding::pluck('id')->all();

        // Simulasi kegagalan setelah ekstraksi (mis. validasi AI) lalu proses ulang.
        $report->forceFill(['status' => ReportStatus::Failed])->save();
        $report->forceFill(['status' => ReportStatus::Queued])->save();
        Storage::disk('local')->delete($revision->file->storage_key); // file tidak dibaca lagi

        ExtractReportJob::dispatchSync($revision->id);

        $this->assertSame(ReportStatus::Validating, $report->refresh()->status);
        $this->assertSame(1, ExtractionResult::count());
        $this->assertSame($findingIds, Finding::pluck('id')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'extraction.reused', 'report_id' => $report->id]);
    }

    public function test_extraction_uses_newest_active_template_version(): void
    {
        $this->activeTemplate()->forceFill(['is_active' => false])->save();
        $v2 = TemplateProfile::create(['name' => 'Format Finding Dummy', 'version' => 2,
            'config' => TemplateConfig::dummyDefault(), 'is_active' => true, 'is_dummy' => true]);

        $report = $this->upload('dummy-lengkap-heading.docx');

        $this->assertSame($v2->id, $report->currentRevision->extraction->template_profile_id);
    }
}
