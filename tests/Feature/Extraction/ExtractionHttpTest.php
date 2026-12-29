<?php

namespace Tests\Feature\Extraction;

use App\Enums\ReportStatus;
use App\Events\ExtractionCompleted;
use App\Events\RevisionQueued;
use App\Models\ExtractionResult;
use App\Models\FindingImage;
use App\Models\TemplateProfile;
use App\Models\User;
use App\Services\Extraction\TemplateConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsReports;
use Tests\Support\DummyFixtures;
use Tests\TestCase;

// FR-VAL-07 (proses ulang), DESIGN 11.2 pratinjau gambar (SEC-06), DESIGN 19.11 profil template (FR-ADM-01).
class ExtractionHttpTest extends TestCase
{
    use BuildsReports, DummyFixtures, RefreshDatabase;

    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->pentester()->create();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_reprocesses_failed_report(): void
    {
        Event::fake([RevisionQueued::class]);
        $report = $this->makeReport($this->owner, ReportStatus::Failed);
        $report->currentRevision->forceFill(['processing_status' => 'failed', 'failure_code' => 'ERR-04', 'failure_message' => 'x'])->save();

        $this->actingAs($this->admin)->get("/reports/{$report->id}")->assertSee('Proses ulang');
        $this->actingAs($this->admin)->post("/admin/reports/{$report->id}/reprocess")->assertRedirect("/reports/{$report->id}");

        $this->assertSame(ReportStatus::Queued, $report->refresh()->status);
        $this->assertNull($report->currentRevision->failure_code);
        $this->assertSame('queued', $report->currentRevision->processing_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.reprocessed', 'report_id' => $report->id, 'actor_id' => $this->admin->id]);
        Event::assertDispatched(RevisionQueued::class, fn ($e) => $e->revisionId === $report->current_revision_id);
    }

    public function test_reprocess_is_limited_to_admin_and_failed_status(): void
    {
        Event::fake([RevisionQueued::class]);
        $failed = $this->makeReport($this->owner, ReportStatus::Failed);
        $this->actingAs($this->owner)->get("/reports/{$failed->id}")->assertDontSee('Proses ulang</button>', false);
        $this->actingAs($this->owner)->post("/admin/reports/{$failed->id}/reprocess")->assertForbidden();

        $queued = $this->makeReport($this->owner, ReportStatus::PendingReview);
        $this->actingAs($this->admin)->from("/reports/{$queued->id}")->post("/admin/reports/{$queued->id}/reprocess")
            ->assertRedirect("/reports/{$queued->id}")->assertSessionHas('error');
        $this->assertSame(ReportStatus::PendingReview, $queued->refresh()->status);
        Event::assertNotDispatched(RevisionQueued::class);
    }

    public function test_evidence_images_are_served_only_to_authorized_users(): void
    {
        Event::fake([ExtractionCompleted::class]);
        $this->activeTemplate();
        $this->actingAs($this->owner)->postJson('/reports', [
            'project_name' => 'Dummy', 'project_code' => 'DUM-1', 'file' => $this->dummyUpload('dummy-lengkap-heading.docx'),
        ])->assertCreated();
        $image = FindingImage::firstOrFail();
        $revision = $image->revision;
        $url = "/revisions/{$revision->id}/images/{$image->id}";

        $this->actingAs($this->owner)->get("/reports/{$revision->report_id}/revisions/{$revision->id}")->assertOk()->assertSee($url.'/original');
        $response = $this->actingAs($this->owner)->get($url.'/original')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('sandbox', $response->headers->get('Content-Security-Policy'));
        $this->actingAs($this->admin)->get($url.'/original')->assertOk();

        // Belum ada varian tersensor, pengguna lain, reviewer sebelum PENDING_REVIEW, varian tidak dikenal.
        $this->actingAs($this->owner)->get($url.'/sanitized')->assertNotFound();
        $this->actingAs(User::factory()->pentester()->create())->get($url.'/original')->assertNotFound();
        $this->actingAs(User::factory()->reviewer()->create())->get($url.'/original')->assertNotFound();
        $this->actingAs($this->owner)->get($url.'/raw')->assertNotFound();

        // Gambar dari revisi lain tidak dapat dibuka lewat revisi milik sendiri.
        $mine = $this->makeReport($this->owner);
        $this->actingAs($this->owner)->get("/revisions/{$mine->current_revision_id}/images/{$image->id}/original")->assertNotFound();
    }

    public function test_template_pages_are_admin_only(): void
    {
        $profile = $this->activeTemplate();
        foreach (['/admin/templates', "/admin/templates/{$profile->id}", "/admin/templates/{$profile->id}/export"] as $url) {
            $this->actingAs($this->owner)->get($url)->assertForbidden();
            $this->actingAs(User::factory()->reviewer()->create())->get($url)->assertForbidden();
        }
        $this->actingAs($this->owner)->post('/admin/templates', ['name' => 'x', 'config' => '{}'])->assertForbidden();
        $this->actingAs($this->owner)->post("/admin/templates/{$profile->id}/activate")->assertForbidden();
    }

    public function test_admin_creates_new_version_and_activates_it(): void
    {
        $v1 = $this->activeTemplate();
        $this->actingAs($this->admin)->get('/admin/templates')->assertOk()->assertSee('Format Finding Dummy')->assertSee('DUMMY');

        $config = TemplateConfig::dummyDefault();
        $config['fields'][0]['labels'][] = 'Judul Temuan';
        $this->actingAs($this->admin)->post('/admin/templates', [
            'name' => 'Format Finding Dummy', 'config' => json_encode($config), 'is_dummy' => '1', 'activate' => '0',
        ])->assertRedirect();

        $v2 = TemplateProfile::where('version', 2)->firstOrFail();
        $this->assertFalse($v2->is_active);
        $this->assertSame($this->admin->id, $v2->created_by);
        $this->assertContains('Judul Temuan', $v2->config['fields'][0]['labels']);
        $this->assertEquals(TemplateConfig::dummyDefault(), $v1->refresh()->config); // versi lama tidak berubah

        $this->actingAs($this->admin)->post("/admin/templates/{$v2->id}/activate")->assertRedirect();
        $this->assertTrue($v2->refresh()->is_active);
        $this->assertFalse($v1->refresh()->is_active);
        $this->assertSame($v2->id, TemplateProfile::active()->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'template.created', 'subject_id' => $v2->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'template.activated', 'subject_id' => $v2->id]);

        $export = $this->actingAs($this->admin)->get("/admin/templates/{$v2->id}/export")->assertOk();
        $this->assertSame(2, json_decode($export->streamedContent(), true)['version']);
    }

    public function test_invalid_template_config_is_rejected(): void
    {
        $this->activeTemplate();
        $this->actingAs($this->admin)->from('/admin/templates')->post('/admin/templates', ['name' => 'Uji', 'config' => '{rusak'])
            ->assertRedirect('/admin/templates')->assertSessionHasErrors(['config' => 'Konfigurasi bukan JSON yang valid.']);

        $config = TemplateConfig::dummyDefault();
        $config['finding_start']['patterns'] = ['(tidak ditutup'];
        $this->actingAs($this->admin)->from('/admin/templates')->post('/admin/templates', ['name' => 'Uji', 'config' => json_encode($config)])
            ->assertSessionHasErrors('config');

        $this->assertSame(1, TemplateProfile::count());
    }

    public function test_preview_segments_stored_blocks_without_saving(): void
    {
        Event::fake([ExtractionCompleted::class]);
        $this->activeTemplate();
        $this->actingAs($this->owner)->postJson('/reports', [
            'project_name' => 'Dummy', 'project_code' => 'DUM-1', 'file' => $this->dummyUpload('dummy-bermasalah-tabel.docx'),
        ])->assertCreated();
        $extraction = ExtractionResult::firstOrFail();

        // Tanpa label "Risiko", semua finding kehilangan field wajib itu.
        $config = TemplateConfig::dummyDefault();
        foreach ($config['fields'] as &$field) {
            if ($field['key'] === 'risk') {
                $field['labels'] = ['Label Yang Tidak Ada'];
            }
        }
        unset($field);

        $this->actingAs($this->admin)->from('/admin/templates')
            ->post('/admin/templates/preview', ['config' => json_encode($config), 'extraction_id' => $extraction->id])
            ->assertRedirect('/admin/templates#preview');
        $this->actingAs($this->admin)->get('/admin/templates')->assertOk()
            ->assertSee('Hasil pratinjau')->assertSee('5 tidak cocok template');

        $this->assertSame(1, TemplateProfile::count());
        $this->assertSame(1, $extraction->refresh()->unmatched_count);
    }
}
