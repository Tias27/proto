<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsReports;
use Tests\TestCase;

/** DESIGN 19.12, FR-ADM-02, FR-AUD-01, FR-AUD-02: log aktivitas untuk Admin. */
class AuditLogTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create(['name' => 'Admin Satu']);
    }

    private function entry(string $action, ?User $actor, array $attrs = []): AuditLog
    {
        return AuditLog::create($attrs + ['action' => $action, 'actor_id' => $actor?->id, 'ip' => '10.0.0.5']);
    }

    public function test_only_admin_can_open_the_log_and_menu_links_to_it(): void
    {
        $this->actingAs(User::factory()->pentester()->create())->get('/admin/audit')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/audit')->assertOk()->assertSee('Log Aktivitas');
        $this->actingAs($this->admin)->get('/dashboard')->assertSee(route('admin.audit.index'));
    }

    public function test_rows_show_time_user_action_subject_summary_and_details(): void
    {
        $owner = User::factory()->pentester()->create(['name' => 'Pentester Dua']);
        $report = $this->makeReport($owner, ReportStatus::Returned, ['project_name' => 'Proyek Audit']);
        $this->entry('validation.completed', null, ['subject_type' => 'Report', 'subject_id' => $report->id, 'report_id' => $report->id,
            'before' => ['status' => 'VALIDATING'], 'after' => ['status' => 'RETURNED', 'major' => 2]]);
        $this->entry('auth.login', $owner);

        $this->actingAs($this->admin)->get('/admin/audit')->assertOk()
            ->assertSeeInOrder(['Pentester Dua', 'Login', 'Sistem', 'Validasi selesai'])
            ->assertSee('Report #'.$report->id)
            ->assertSee('Proyek Audit')
            ->assertSee('Status VALIDATING menjadi RETURNED')
            ->assertSee('&quot;major&quot;: 2', false)
            ->assertSee('IP 10.0.0.5')
            ->assertDontSee('Hapus log');
    }

    public function test_filters_by_user_action_date_and_report(): void
    {
        $owner = User::factory()->pentester()->create(['name' => 'Pentester Dua']);
        $report = $this->makeReport($owner, ReportStatus::Queued, ['project_name' => 'Proyek Satu', 'project_code' => 'PRJ-AUD']);
        $old = $this->entry('report.uploaded', $owner, ['report_id' => $report->id, 'after' => ['project' => 'lama']]);
        $old->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();
        $this->entry('report.uploaded', $owner, ['report_id' => $report->id, 'after' => ['project' => 'baru']]);
        $this->entry('auth.login', $this->admin, ['after' => ['project' => 'login-admin']]);
        $this->entry('kb.reembedded', null, ['after' => ['project' => 'sistem']]);

        $see = fn (array $query) => $this->actingAs($this->admin)->get(route('admin.audit.index', $query))->assertOk();

        $see(['actor' => $owner->id])->assertSee('project: baru')->assertSee('project: lama')->assertDontSee('login-admin');
        $see(['actor' => 'system'])->assertSee('project: sistem')->assertDontSee('project: baru');
        $see(['action' => 'auth.login'])->assertSee('login-admin')->assertDontSee('project: baru');
        $see(['from' => now()->subDays(2)->toDateString()])->assertSee('project: baru')->assertDontSee('project: lama');
        $see(['report' => 'PRJ-AUD'])->assertSee('project: baru')->assertDontSee('login-admin');
        $see(['report' => (string) $report->id])->assertSee('project: lama')->assertDontSee('project: sistem');
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->admin)->get(route('admin.audit.index', ['actor' => 'x; drop']))->assertSessionHasErrors('actor');
        $this->actingAs($this->admin)->get(route('admin.audit.index', ['from' => '2026-12-30', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
    }

    public function test_summary_and_labels(): void
    {
        $this->assertSame('Login gagal', AuditView::label('auth.login_failed'));
        $this->assertSame('aksi.baru', AuditView::label('aksi.baru'), 'aksi yang belum dikenal tampil apa adanya');
        $this->assertSame('Diubah: role', AuditView::summary(new AuditLog(['before' => ['role' => 'pentester', 'name' => 'A'], 'after' => ['role' => 'admin', 'name' => 'A']])));
        $this->assertSame('method: ip_whitelist', AuditView::summary(new AuditLog(['after' => ['method' => 'ip_whitelist']])));
        $this->assertSame('', AuditView::summary(new AuditLog));
    }
}
