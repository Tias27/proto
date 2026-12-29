<?php

namespace Tests\Feature\Reports;

use App\Enums\ReportStatus;
use App\Events\RevisionQueued;
use App\Models\ReportRevision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsReports;
use Tests\Support\SampleFiles;
use Tests\TestCase;

// FR-UPL-05, FR-REV-01, BR-09, DESIGN 11.4.
class RevisionTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Event::fake([RevisionQueued::class]);
        $this->owner = User::factory()->pentester()->create();
    }

    public function test_owner_uploads_revision_for_returned_report(): void
    {
        $report = $this->makeReport($this->owner, ReportStatus::Returned, ['status_source' => 'reviewer']);
        $first = $report->currentRevision;

        $this->actingAs($this->owner)->get("/reports/{$report->id}/revisions/create")->assertOk()->assertSee('Unggah revisi');
        $this->actingAs($this->owner)->postJson("/reports/{$report->id}/revisions", ['file' => SampleFiles::docx(), 'notes' => 'Perbaikan CVSS'])
            ->assertCreated()->assertJsonPath('data.redirect', route('reports.show', $report));

        $report->refresh();
        $this->assertSame(ReportStatus::Queued, $report->status);
        $this->assertNull($report->status_source);
        $this->assertSame(2, $report->latest_revision_no);
        $second = $report->currentRevision;
        $this->assertSame($first->id, $second->previous_revision_id);
        $this->assertSame('Perbaikan CVSS', $second->notes);
        // Revisi lama tidak berubah.
        $this->assertSame($first->sha256, ReportRevision::find($first->id)->sha256);
        $this->assertDatabaseHas('audit_logs', ['action' => 'revision.uploaded', 'report_id' => $report->id]);
        Event::assertDispatched(RevisionQueued::class, fn ($e) => $e->revisionId === $second->id);
    }

    public function test_revision_rejected_when_status_is_not_returned(): void
    {
        foreach ([ReportStatus::Queued, ReportStatus::PendingReview, ReportStatus::Approved] as $status) {
            $report = $this->makeReport($this->owner, $status);
            $this->actingAs($this->owner)->postJson("/reports/{$report->id}/revisions", ['file' => SampleFiles::pdf()])
                ->assertStatus(409)->assertJsonPath('error.code', 'HTTP_409');
            $this->actingAs($this->owner)->get("/reports/{$report->id}/revisions/create")
                ->assertRedirect(route('reports.show', $report))->assertSessionHas('error');
            $this->assertSame(1, $report->revisions()->count());
        }
    }

    public function test_revision_rejected_while_ai_return_is_under_review(): void
    {
        $reviewer = User::factory()->reviewer()->create();
        $report = $this->makeReport($this->owner, ReportStatus::InReview, [
            'claimed_by' => $reviewer->id, 'claimed_at' => now(), 'claim_return_status' => 'RETURNED',
        ]);

        $this->actingAs($this->owner)->postJson("/reports/{$report->id}/revisions", ['file' => SampleFiles::pdf()])
            ->assertStatus(409)->assertJsonPath('error.message', 'Laporan sedang ditinjau reviewer. Revisi belum dapat diunggah.');
    }

    public function test_other_user_gets_404_before_validation(): void
    {
        $report = $this->makeReport($this->owner, ReportStatus::Returned, ['status_source' => 'ai']);
        $other = User::factory()->pentester()->create();

        // Tanpa file pun hasilnya 404, bukan 422: keberadaan laporan tidak bocor.
        $this->actingAs($other)->postJson("/reports/{$report->id}/revisions", [])->assertNotFound();
        $this->actingAs($other)->get("/reports/{$report->id}/revisions/create")->assertNotFound();
    }

    public function test_invalid_revision_file_keeps_report_returned(): void
    {
        $report = $this->makeReport($this->owner, ReportStatus::Returned, ['status_source' => 'ai']);
        $this->actingAs($this->owner)->postJson("/reports/{$report->id}/revisions", ['file' => SampleFiles::text('r.pdf')])
            ->assertUnprocessable();

        $this->assertSame(ReportStatus::Returned, $report->refresh()->status);
        $this->assertSame(1, $report->revisions()->count());
    }

    public function test_revision_duplicate_of_previous_revision_warns(): void
    {
        $report = $this->makeReport($this->owner, ReportStatus::Returned, ['status_source' => 'ai']);
        $content = Storage::disk('local')->get($report->currentRevision->file->storage_key);
        $same = SampleFiles::text('ulang.pdf', $content);

        $this->actingAs($this->owner)->postJson("/reports/{$report->id}/revisions", ['file' => $same])
            ->assertStatus(409)->assertJsonPath('error.code', 'DUPLICATE');
    }
}
