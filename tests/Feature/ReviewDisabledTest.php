<?php

namespace Tests\Feature;

use App\Enums\ReportStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Workflow\ReportWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsReports;
use Tests\TestCase;

/** Mode fokus pentester (config workflow.review_enabled = false): tidak ada tahap reviewer. */
class ReviewDisabledTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['workflow.review_enabled' => false]);
    }

    public function test_transition_to_approved_without_reviewer_exists_only_in_this_mode(): void
    {
        $this->assertTrue(ReportWorkflow::allowed(ReportStatus::Validating, ReportStatus::Approved));
        $this->assertTrue(ReportWorkflow::allowed(ReportStatus::PendingReview, ReportStatus::Approved));
        $this->assertFalse(ReportWorkflow::allowed(ReportStatus::Returned, ReportStatus::Approved));

        config(['workflow.review_enabled' => true]);
        $this->assertFalse(ReportWorkflow::allowed(ReportStatus::Validating, ReportStatus::Approved));
        $this->assertFalse(ReportWorkflow::allowed(ReportStatus::PendingReview, ReportStatus::Approved));
    }

    public function test_reviewer_account_is_signed_out_and_review_pages_are_hidden(): void
    {
        $reviewer = User::factory()->reviewer()->create();

        $this->actingAs($reviewer)->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Peran reviewer tidak aktif. Aplikasi berjalan tanpa tahap review.');
        $this->assertGuest();

        $this->actingAs(User::factory()->admin()->create())->get('/review')->assertNotFound();
    }

    public function test_reviewer_works_again_when_review_stage_is_enabled(): void
    {
        config(['workflow.review_enabled' => true]);

        $this->actingAs(User::factory()->reviewer()->create())->get('/review')->assertOk();
    }

    public function test_pentester_pages_do_not_mention_reviewer(): void
    {
        $owner = User::factory()->pentester()->create();
        $passed = $this->makeReport($owner, ReportStatus::Approved, ['status_source' => 'ai']);
        $this->makeReport($owner, ReportStatus::Returned, ['status_source' => 'ai']);

        foreach (['/dashboard', '/reports', '/reports/create', route('reports.show', $passed)] as $url) {
            $html = $this->actingAs($owner)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsStringIgnoringCase('reviewer', strip_tags($html), $url);
        }

        $this->actingAs($owner)->get('/dashboard')->assertSee('Lolos pemeriksaan');
        $this->actingAs($owner)->get('/reports')->assertDontSee('Menunggu review')->assertSee('Lolos pemeriksaan');
        $this->actingAs($owner)->get(route('reports.show', $passed))
            ->assertSee('Tidak ada finding yang perlu perbaikan besar.');
    }

    public function test_login_page_shows_flow_without_reviewer(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('Periksa setiap finding sebelum laporan dikirim.')
            ->assertDontSee('Reviewer');
    }

    public function test_leftover_pending_reports_are_approved_by_command_with_audit(): void
    {
        $owner = User::factory()->pentester()->create();
        $pending = $this->makeReport($owner, ReportStatus::PendingReview);
        $inReview = $this->makeReport($owner, ReportStatus::InReview);

        $this->artisan('reports:approve-pending', ['--force' => true])
            ->expectsOutput('1 laporan dinyatakan lolos pemeriksaan.')
            ->expectsOutput('1 laporan masih berstatus sedang direview dan tidak diubah.')
            ->assertSuccessful();

        $this->assertSame([ReportStatus::Approved, 'ai'], [$pending->refresh()->status, $pending->status_source]);
        $this->assertSame(ReportStatus::InReview, $inReview->refresh()->status);
        $log = AuditLog::where('action', 'report.approved_without_review')->sole();
        $this->assertSame(['PENDING_REVIEW', 'APPROVED'], [$log->before['status'], $log->after['status']]);
    }

    public function test_command_refuses_when_review_stage_is_enabled(): void
    {
        config(['workflow.review_enabled' => true]);
        $pending = $this->makeReport(User::factory()->pentester()->create(), ReportStatus::PendingReview);

        $this->artisan('reports:approve-pending', ['--force' => true])->assertFailed();
        $this->assertSame(ReportStatus::PendingReview, $pending->refresh()->status);
    }
}
