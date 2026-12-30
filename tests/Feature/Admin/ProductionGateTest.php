<?php

namespace Tests\Feature\Admin;

use App\Models\KbDocument;
use App\Models\User;
use App\Models\ValidationRule;
use App\Services\Documents\ToolChecker;
use App\Services\System\ProductionGate;
use Database\Seeders\ValidationRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/** PRD 21.3: syarat sebelum laporan asli diproses, tampil di Status Sistem. */
class ProductionGateTest extends TestCase
{
    use RefreshDatabase;

    private function gate(bool $tesseract = true): array
    {
        $tools = Mockery::mock(ToolChecker::class);
        $tools->shouldReceive('available')->with('tesseract')->andReturn($tesseract);
        $tools->shouldReceive('status')->andReturn([]);
        $this->app->instance(ToolChecker::class, $tools);

        return collect(app(ProductionGate::class)->checks())->keyBy(fn ($c) => strtok($c['label'], ' '))->all();
    }

    public function test_unready_environment_lists_each_failing_condition(): void
    {
        $this->seed(ValidationRuleSeeder::class);
        KbDocument::create(['title' => 'Standar Dummy', 'category' => 'standard', 'effective_date' => '2026-01-01', 'is_active' => true, 'is_dummy' => true]);
        config(['ai.base_url' => 'http://202.0.2.1:20128/v1', 'ai.embedding_base_url' => 'https://embed.test']);

        $c = $this->gate(tesseract: false);

        $this->assertSame('fail', $c['Endpoint']['status']);
        $this->assertStringContainsString('Endpoint chat tidak memakai HTTPS', $c['Endpoint']['detail']);
        $this->assertSame('fail', $c['Sensor']['status']);
        $this->assertSame(['fail', 'Masa simpan file laporan dan gambar belum ditetapkan.'], [$c['Masa']['status'], $c['Masa']['detail']]);
        $this->assertSame('fail', $c['Standar']['status']);
        $this->assertStringContainsString('aturan masih berstatus usulan', $c['Standar']['detail']);
        $this->assertStringContainsString('1 dokumen knowledge base aktif masih dummy', $c['Standar']['detail']);
        $this->assertFalse(app(ProductionGate::class)->ready());
    }

    public function test_conditions_turn_ok_when_met(): void
    {
        $this->seed(ValidationRuleSeeder::class);
        ValidationRule::query()->update(['is_proposal' => false]);
        KbDocument::create(['title' => 'Standar Resmi', 'category' => 'standard', 'effective_date' => '2026-01-01', 'is_active' => true, 'is_dummy' => false]);
        config(['ai.base_url' => 'https://ai.kantor.test/v1', 'ai.embedding_base_url' => '',
            'retention.report_files_days' => 365, 'retention.extracted_images_days' => 180]);

        $c = $this->gate();

        foreach (['Endpoint', 'Sensor', 'Masa', 'Standar'] as $key) {
            $this->assertSame('ok', $c[$key]['status'], $key);
        }
    }

    public function test_grant_parsing_flags_update_or_delete_on_log_tables(): void
    {
        $this->assertSame(['*.*'], ProductionGate::grantViolations(['GRANT SELECT, INSERT, UPDATE, DELETE, CREATE ON *.* TO `root`@`localhost`'], 'devqc'));
        $this->assertSame(['`devqc`.*'], ProductionGate::grantViolations(['GRANT ALL PRIVILEGES ON `devqc`.* TO `app`@`%`'], 'devqc'));
        $this->assertSame(['`devqc`.`audit_logs`'], ProductionGate::grantViolations(['GRANT DELETE ON `devqc`.`audit_logs` TO `app`@`%`'], 'devqc'));
        $this->assertSame([], ProductionGate::grantViolations([
            'GRANT USAGE ON *.* TO `app`@`%`',
            'GRANT SELECT, INSERT ON `devqc`.`audit_logs` TO `app`@`%`',
            'GRANT SELECT, INSERT, UPDATE, DELETE ON `devqc`.`reports` TO `app`@`%`',
            'GRANT UPDATE ON `lain`.* TO `app`@`%`',
        ], 'devqc'), 'hak tulis pada tabel lain atau database lain tidak masalah');
    }

    public function test_system_page_shows_the_checklist(): void
    {
        $this->gate();
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.system'))->assertOk()
            ->assertSee('Syarat sebelum laporan asli diproses (PRD 21.3)')
            ->assertSee('Belum siap: pakai laporan dummy saja')
            ->assertSee('Akun database aplikasi tidak dapat mengubah atau menghapus log (SEC-12)');
    }
}
