<?php

namespace Tests\Feature\Reports;

use App\Enums\ReportStatus;
use App\Events\RevisionQueued;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\ReportFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReports;
use Tests\Support\SampleFiles;
use Tests\TestCase;

// FR-UPL-01 s.d. FR-UPL-06, SEC-03 s.d. SEC-05.
class UploadTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    private User $pentester;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Event::fake([RevisionQueued::class]);
        $this->pentester = User::factory()->pentester()->create();
    }

    private function upload(array $data, ?User $as = null, bool $json = true)
    {
        $data += ['project_name' => 'Aplikasi Dummy', 'project_code' => 'DUM-001'];
        $req = $this->actingAs($as ?? $this->pentester);

        return $json ? $req->postJson('/reports', $data) : $req->post('/reports', $data);
    }

    public function test_upload_page_shows_limits(): void
    {
        $this->actingAs($this->pentester)->get('/reports/create')->assertOk()
            ->assertSee('Ukuran maksimal 50 MB')->assertSee('data-upload', false);
    }

    public function test_valid_pdf_is_stored_privately_with_hash_and_queued(): void
    {
        $file = SampleFiles::pdf();
        $sha = hash_file('sha256', $file->getRealPath());

        $res = $this->upload(['file' => $file, 'notes' => 'Catatan awal']);

        $report = Report::sole();
        $res->assertCreated()->assertJsonPath('data.redirect', route('reports.show', $report))->assertJsonPath('error', null);
        $this->assertSame(ReportStatus::Queued, $report->status);
        $this->assertSame(1, $report->latest_revision_no);
        $this->assertSame('Catatan awal', $report->notes);

        $stored = ReportFile::sole();
        $this->assertSame($sha, $stored->sha256);
        $this->assertSame($sha, $report->currentRevision->sha256);
        $this->assertSame('pdf', $stored->kind);
        // SEC-05: nama file di disk memakai UUID, bukan nama asli.
        $this->assertMatchesRegularExpression('#^reports/\d{4}/\d{2}/[0-9a-f-]{36}\.pdf$#', $stored->storage_key);
        $this->assertStringNotContainsString('laporan', $stored->storage_key);
        Storage::disk('local')->assertExists($stored->storage_key);

        Event::assertDispatched(RevisionQueued::class, fn ($e) => $e->revisionId === $report->current_revision_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.uploaded', 'report_id' => $report->id, 'actor_id' => $this->pentester->id]);
    }

    public function test_valid_docx_and_doc_are_accepted(): void
    {
        $this->upload(['file' => SampleFiles::docx()])->assertCreated();
        $this->upload(['file' => SampleFiles::doc(), 'project_code' => 'DUM-002'])->assertCreated();
        $this->assertEqualsCanonicalizing(['docx', 'doc'], ReportFile::pluck('kind')->all());
    }

    public function test_form_without_javascript_redirects_to_detail(): void
    {
        $res = $this->upload(['file' => SampleFiles::pdf()], json: false);
        $res->assertRedirect(route('reports.show', Report::sole()))->assertSessionHas('success');
    }

    /** @return array<string, array{0: \Closure}> */
    public static function invalidFiles(): array
    {
        return [
            'teks berekstensi pdf' => [fn () => SampleFiles::text('laporan.pdf')],
            'teks berekstensi docx' => [fn () => SampleFiles::text('laporan.docx')],
            'zip tanpa word/document.xml' => [fn () => SampleFiles::docx('laporan.docx', withDocument: false)],
            'pdf berekstensi docx' => [fn () => SampleFiles::pdf('laporan.docx')],
            'ole tanpa stream WordDocument' => [fn () => SampleFiles::doc('laporan.doc', wordStream: false)],
            'ekstensi tidak didukung' => [fn () => SampleFiles::text('laporan.txt')],
            'executable berekstensi pdf' => [fn () => SampleFiles::text('laporan.pdf', "MZ\x90\0\x03\0\0\0")],
        ];
    }

    #[DataProvider('invalidFiles')]
    public function test_file_with_wrong_content_is_rejected_and_nothing_is_saved(\Closure $make): void
    {
        $this->upload(['file' => $make()])->assertUnprocessable()->assertJsonValidationErrors('file', 'error.fields');

        $this->assertSame(0, Report::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        Event::assertNotDispatched(RevisionQueued::class);
    }

    public function test_oversized_file_is_rejected_before_storing(): void
    {
        config(['documents.max_upload_mb' => 1]);
        $big = UploadedFile::fake()->create('besar.pdf', 1100, 'application/pdf');

        $this->upload(['file' => $big])->assertUnprocessable()
            ->assertJsonPath('error.fields.file.0', 'Ukuran file melebihi batas 1 MB.');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_metadata_is_required(): void
    {
        $this->actingAs($this->pentester)->postJson('/reports', ['file' => SampleFiles::pdf()])
            ->assertUnprocessable()->assertJsonValidationErrors(['project_name', 'project_code'], 'error.fields');
        $this->assertSame(0, Report::count());
    }

    public function test_duplicate_warns_and_can_be_confirmed(): void
    {
        $this->upload(['file' => SampleFiles::pdf(marker: 'SAMA')])->assertCreated();
        $first = Report::sole();

        $this->upload(['file' => SampleFiles::pdf(marker: 'SAMA')])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'DUPLICATE')
            ->assertJsonPath('error.reports.0.url', route('reports.show', $first))
            ->assertJsonPath('error.others', 0);
        $this->assertSame(1, Report::count());

        $this->upload(['file' => SampleFiles::pdf(marker: 'SAMA'), 'confirm_duplicate' => '1'])->assertCreated();
        $this->assertSame(2, Report::count());
    }

    public function test_duplicate_of_other_users_report_does_not_leak_details(): void
    {
        $other = User::factory()->pentester()->create();
        $this->upload(['file' => SampleFiles::pdf(marker: 'X'), 'project_name' => 'Rahasia Orang Lain'], $other)->assertCreated();

        $res = $this->upload(['file' => SampleFiles::pdf(marker: 'X')]);
        $res->assertStatus(409)->assertJsonPath('error.others', 1)->assertJsonPath('error.reports', []);
        $this->assertStringNotContainsString('Rahasia Orang Lain', $res->getContent());
    }

    public function test_only_pentester_can_upload(): void
    {
        foreach ([User::factory()->reviewer()->create(), User::factory()->admin()->create()] as $user) {
            $this->upload(['file' => SampleFiles::pdf()], $user)->assertForbidden();
            $this->actingAs($user)->get('/reports/create')->assertForbidden();
        }
        $this->assertSame(0, Report::count());
    }

    public function test_upload_is_throttled(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->upload(['file' => SampleFiles::text('x.txt')])->assertUnprocessable();
        }
        $this->upload(['file' => SampleFiles::pdf()])->assertStatus(429)->assertJsonPath('error.code', 'HTTP_429');
    }

    public function test_storage_route_for_private_disk_is_disabled(): void
    {
        $this->assertFalse(Route::has('storage.local'));
    }

    public function test_failed_database_write_removes_stored_file(): void
    {
        // ERR-01: tidak ada entri parsial. Paksa kegagalan setelah file tersimpan.
        AuditLog::creating(fn () => throw new \RuntimeException('gagal'));
        $this->withoutExceptionHandling();

        try {
            $this->upload(['file' => SampleFiles::pdf()]);
            $this->fail('Seharusnya gagal.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, Report::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
