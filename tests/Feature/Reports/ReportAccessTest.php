<?php

namespace Tests\Feature\Reports;

use App\Enums\ReportStatus;
use App\Models\ReviewAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsReports;
use Tests\TestCase;

// SEC-06, SEC-13, ERR-10, ERR-11, FR-PTR-01, FR-RVW-01, FR-RVW-07, DESIGN 11.3.
class ReportAccessTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->pentester()->create();
    }

    public function test_detail_visibility_per_role(): void
    {
        $queued = $this->makeReport($this->owner, ReportStatus::Queued);
        $pending = $this->makeReport($this->owner, ReportStatus::PendingReview);
        $other = User::factory()->pentester()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();

        $this->get("/reports/{$queued->id}")->assertRedirect('/login');
        $this->actingAs($this->owner)->get("/reports/{$queued->id}")->assertOk()->assertSee($queued->project_name)->assertSee($queued->currentRevision->sha256);
        $this->actingAs($other)->get("/reports/{$queued->id}")->assertNotFound();
        $this->actingAs($reviewer)->get("/reports/{$queued->id}")->assertNotFound();
        $this->actingAs($reviewer)->get("/reports/{$pending->id}")->assertOk();
        $this->actingAs($admin)->get("/reports/{$queued->id}")->assertOk();
    }

    public function test_revision_page_is_scoped_to_its_report(): void
    {
        $a = $this->makeReport($this->owner);
        $b = $this->makeReport($this->owner);

        $this->actingAs($this->owner)->get("/reports/{$a->id}/revisions/{$a->current_revision_id}")->assertOk()->assertSee('Revisi 1');
        $this->actingAs($this->owner)->get("/reports/{$a->id}/revisions/{$b->current_revision_id}")->assertNotFound();
        $this->actingAs(User::factory()->pentester()->create())->get("/reports/{$a->id}/revisions/{$a->current_revision_id}")->assertNotFound();
    }

    public function test_original_file_download_is_protected(): void
    {
        $report = $this->makeReport($this->owner);
        $rev = $report->currentRevision;

        $res = $this->actingAs($this->owner)->get("/revisions/{$rev->id}/files/original");
        $res->assertOk()->assertDownload('laporan.pdf');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));
        $this->assertStringStartsWith('attachment', $res->headers->get('Content-Disposition'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'file.downloaded', 'report_id' => $report->id]);

        $this->actingAs(User::factory()->pentester()->create())->get("/revisions/{$rev->id}/files/original")->assertNotFound();
        $this->actingAs(User::factory()->reviewer()->create())->get("/revisions/{$rev->id}/files/original")->assertNotFound();
    }

    public function test_missing_file_reports_err_11_without_changing_status(): void
    {
        $report = $this->makeReport($this->owner, ReportStatus::Returned, ['status_source' => 'ai']);
        Storage::disk('local')->delete($report->currentRevision->file->storage_key);

        $this->actingAs($this->owner)->get("/revisions/{$report->current_revision_id}/files/original")
            ->assertRedirect(route('reports.show', $report))
            ->assertSessionHas('error', 'File laporan tidak ditemukan. Hubungi Admin.');
        $this->assertSame(ReportStatus::Returned, $report->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'file.missing', 'report_id' => $report->id]);
    }

    public function test_status_json_follows_design_format(): void
    {
        $report = $this->makeReport($this->owner);

        $this->actingAs($this->owner)->getJson("/reports/{$report->id}/status.json")->assertOk()
            ->assertJsonPath('error', null)
            ->assertJsonPath('data.report_id', $report->id)
            ->assertJsonPath('data.revision_no', 1)
            ->assertJsonPath('data.status', 'QUEUED')
            ->assertJsonPath('data.label', ReportStatus::Queued->label())
            ->assertJsonPath('data.progress.stage', 'queued')
            ->assertJsonStructure(['data' => ['progress' => ['stage', 'stage_label', 'done', 'total'], 'updated_at']]);

        $this->actingAs(User::factory()->pentester()->create())->getJson("/reports/{$report->id}/status.json")
            ->assertNotFound()->assertJsonPath('data', null)->assertJsonPath('error.code', 'HTTP_404');
    }

    public function test_processing_report_page_has_polling_indicator(): void
    {
        $report = $this->makeReport($this->owner, ReportStatus::Extracting);
        $this->actingAs($this->owner)->get("/reports/{$report->id}")
            ->assertSee('data-poll-url="'.route('reports.status', $report).'"', false);

        $done = $this->makeReport($this->owner, ReportStatus::Approved);
        $this->actingAs($this->owner)->get("/reports/{$done->id}")->assertDontSee('data-poll-url', false);
    }

    public function test_pentester_list_shows_only_own_reports_and_filters(): void
    {
        $mine = $this->makeReport($this->owner, ReportStatus::Returned, ['project_name' => 'Portal Alpha', 'status_source' => 'ai']);
        $mine2 = $this->makeReport($this->owner, ReportStatus::Queued, ['project_name' => 'Mobile Beta']);
        $theirs = $this->makeReport(User::factory()->pentester()->create(), ReportStatus::Queued, ['project_name' => 'Milik Orang Lain']);

        $this->actingAs($this->owner)->get('/reports')->assertOk()
            ->assertSee('Portal Alpha')->assertSee('Mobile Beta')->assertDontSee('Milik Orang Lain');
        $this->actingAs($this->owner)->get('/reports?status=RETURNED')->assertSee('Portal Alpha')->assertDontSee('Mobile Beta');
        $this->actingAs($this->owner)->get('/reports?q=beta')->assertSee('Mobile Beta')->assertDontSee('Portal Alpha');
        $this->actingAs($this->owner)->get('/reports?q=%25')->assertSee('Tidak ada laporan yang cocok dengan filter.');
        $this->actingAs($this->owner)->get('/reports?from='.now()->addDay()->format('Y-m-d'))->assertDontSee('Portal Alpha');
        $this->actingAs($this->owner)->get('/reports?status=BOGUS')->assertSessionHasErrors('status');
        $this->actingAs(User::factory()->reviewer()->create())->get('/reports')->assertForbidden();
    }

    public function test_reviewer_queue_and_history(): void
    {
        $reviewer = User::factory()->reviewer()->create();
        $pending = $this->makeReport($this->owner, ReportStatus::PendingReview, ['project_name' => 'Antre Satu']);
        $aiReturned = $this->makeReport($this->owner, ReportStatus::Returned, ['project_name' => 'Kembali AI', 'status_source' => 'ai']);
        $reviewerReturned = $this->makeReport($this->owner, ReportStatus::Returned, ['project_name' => 'Kembali Reviewer', 'status_source' => 'reviewer']);
        $queued = $this->makeReport($this->owner, ReportStatus::Queued, ['project_name' => 'Masih Diproses']);

        $this->actingAs($reviewer)->get('/review')->assertOk()
            ->assertSee('Antre Satu')->assertSee('Kembali AI')->assertSee('Dikembalikan oleh AI')
            ->assertDontSee('Kembali Reviewer')->assertDontSee('Masih Diproses');
        $this->actingAs($reviewer)->get('/review?status=RETURNED')->assertSee('Kembali AI')->assertDontSee('Antre Satu')->assertDontSee('Kembali Reviewer');

        ReviewAction::create(['report_id' => $reviewerReturned->id, 'revision_id' => $reviewerReturned->current_revision_id, 'reviewer_id' => $reviewer->id, 'action' => 'claim']);
        $this->actingAs($reviewer)->get('/review/history')->assertOk()->assertSee('Kembali Reviewer')->assertDontSee('Antre Satu');

        // Dashboard reviewer dengan antrean berisi tidak error (tautan detail tersedia).
        $this->actingAs($reviewer)->get('/dashboard')->assertOk()->assertSee(route('reports.show', $pending));
        $this->actingAs($this->owner)->get('/review')->assertForbidden();
    }

    public function test_admin_sees_all_reports_with_owner_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->pentester()->create();
        $this->makeReport($this->owner, ReportStatus::Queued, ['project_name' => 'Punya Satu']);
        $this->makeReport($other, ReportStatus::Failed, ['project_name' => 'Punya Dua']);

        $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertSee('Punya Satu')->assertSee('Punya Dua');
        $this->actingAs($admin)->get('/admin/reports?owner='.$other->id)->assertSee('Punya Dua')->assertDontSee('Punya Satu');
        $this->actingAs($this->owner)->get('/admin/reports')->assertForbidden();
    }
}
