<?php

namespace Tests\Feature\Validation;

use App\Enums\FindingClass;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\ValidationRule;
use App\Services\Validation\DefaultRules;
use App\Services\Validation\RuleEngine;
use Database\Seeders\ValidationRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// FR-CLS-01, FR-CLS-03, BR-04, BR-12, BR-15, PRD 15.1.
class RuleEngineTest extends TestCase
{
    use RefreshDatabase;

    private RuleEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ValidationRuleSeeder::class);
        $this->engine = app(RuleEngine::class);
    }

    private function classify(array $signals, bool $review = false): array
    {
        return RuleEngine::classify($this->engine->snapshot(), $signals, $review);
    }

    public function test_defaults_cover_prd_table_as_proposals(): void
    {
        $this->assertSame(count(DefaultRules::all()), ValidationRule::current()->count());
        $this->assertSame(0, ValidationRule::where('is_proposal', false)->count(), 'BR-12: semua usulan');
        $this->assertSame(1, $this->engine->setVersion());

        $this->seed(ValidationRuleSeeder::class);
        $this->assertSame(count(DefaultRules::all()), ValidationRule::count(), 'seeder idempoten');
        $this->assertSame(1, $this->engine->setVersion());
    }

    public function test_classification_takes_highest_class_and_lists_rule_codes(): void
    {
        $this->assertSame([FindingClass::Pass, []], array_values(array_slice($this->classify([]), 0, 2)));

        $minor = $this->classify(['NAME_TOO_GENERIC', 'EV_PARTIAL']);
        $this->assertSame(FindingClass::Minor, $minor['class']);
        $this->assertSame(['NAME_TOO_GENERIC', 'EV_PARTIAL'], $minor['rule_codes']);

        $major = $this->classify(['NAME_TOO_GENERIC', 'FIELD_MISSING:endpoint', 'SEVERITY_BAND_MISMATCH']);
        $this->assertSame(FindingClass::Major, $major['class']);
        $this->assertSame(['NAME_TOO_GENERIC', 'INFO_MISSING', 'SEVERITY_BAND_MISMATCH'], $major['rule_codes']);

        $this->assertSame(['TIDAK_DIKENAL'], $this->classify(['TIDAK_DIKENAL'])['unmatched']);
        $this->assertSame(['WRITING_MINOR', 'REF_INCOMPLETE'], $this->classify(['STANDARD_FORMAT_INVALID', 'OWASP_MISSING', 'CWE_MISSING'])['rule_codes']);
    }

    public function test_human_review_flag_is_at_least_minor_even_when_rule_disabled(): void
    {
        $this->assertSame(FindingClass::Minor, $this->classify([], true)['class'], 'BR-04');

        $rule = ValidationRule::current()->where('code', 'KB_REF_NOT_FOUND')->firstOrFail();
        $this->engine->update($rule, ['is_enabled' => false, 'default_class' => 'MINOR'], User::factory()->create(['role' => Role::Admin])->id);
        $res = $this->classify(['KB_REF_NOT_FOUND'], true);
        $this->assertSame(FindingClass::Minor, $res['class']);
        $this->assertSame([], $res['rule_codes'], 'aturan nonaktif tidak tercatat sebagai pemicu');
    }

    public function test_admin_update_creates_new_version_and_old_snapshot_still_classifies_the_same(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $before = $this->engine->snapshot();
        $rule = ValidationRule::current()->where('code', 'NAME_TOO_GENERIC')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.rules.update', $rule), ['is_enabled' => '1', 'default_class' => 'MAJOR'])
            ->assertRedirect()->assertSessionHas('success');

        $new = ValidationRule::current()->where('code', 'NAME_TOO_GENERIC')->firstOrFail();
        $this->assertSame([2, FindingClass::Major], [$new->version, $new->default_class]);
        $this->assertFalse($rule->refresh()->is_current, 'versi lama tetap tersimpan, tidak berlaku');
        $this->assertSame(2, $this->engine->setVersion());
        $log = AuditLog::where('action', 'rule.updated')->firstOrFail();
        $this->assertEquals(['is_enabled' => true, 'default_class' => 'MINOR', 'version' => 1], $log->before); // MySQL JSON mengurutkan ulang kunci
        $this->assertSame('MAJOR', $log->after['default_class']);

        // FR-CLS-01/BR-15: hasil dapat dihitung ulang dengan snapshot lama.
        $this->assertSame(FindingClass::Minor, RuleEngine::classify($before, ['NAME_TOO_GENERIC'], false)['class']);
        $this->assertSame(FindingClass::Major, $this->classify(['NAME_TOO_GENERIC'])['class']);

        // Tanpa perubahan: tidak ada versi baru.
        $this->actingAs($admin)->patch(route('admin.rules.update', $new), ['is_enabled' => '1', 'default_class' => 'MAJOR'])->assertSessionHas('success', 'Tidak ada perubahan.');
        $this->assertSame(2, $this->engine->setVersion());

        // Versi lama tidak dapat diubah.
        $this->actingAs($admin)->patch(route('admin.rules.update', $rule), ['is_enabled' => '0', 'default_class' => 'MINOR'])->assertSessionHas('error');
        $this->assertSame(2, ValidationRule::where('code', 'NAME_TOO_GENERIC')->count());
    }

    public function test_rule_update_validation_and_access(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $rule = ValidationRule::current()->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.rules.update', $rule), ['is_enabled' => 'ya', 'default_class' => 'PASS'])
            ->assertSessionHasErrors(['is_enabled', 'default_class']);

        $this->actingAs($admin)->get(route('admin.rules.index'))->assertOk()
            ->assertSee('Semua aturan berstatus USULAN')->assertSee('Nama tidak menggambarkan kerentanan.')->assertSee('Versi himpunan aturan saat ini: 1');

        foreach ([Role::Pentester, Role::Reviewer] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('admin.rules.index'))->assertForbidden();
            $this->actingAs($user)->patch(route('admin.rules.update', $rule), ['is_enabled' => '0', 'default_class' => 'MINOR'])->assertForbidden();
        }
        $this->assertSame(1, $rule->refresh()->version);
        $this->assertTrue($rule->is_enabled);
    }

    public function test_admin_downloads_current_rules_as_json(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $rule = ValidationRule::current()->where('code', 'NAME_TOO_GENERIC')->firstOrFail();
        app(RuleEngine::class)->update($rule, ['is_enabled' => false, 'default_class' => 'MAJOR'], $admin->id);

        $this->actingAs($admin)->get(route('admin.rules.index'))->assertSee(route('admin.rules.export'));
        $response = $this->actingAs($admin)->get(route('admin.rules.export'))->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertDownload('aturan-validasi-v2.json');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $json = json_decode($response->streamedContent(), true);
        $this->assertSame(2, $json['rule_set_version']);
        $this->assertCount(count(DefaultRules::all()), $json['rules'], 'hanya versi aturan yang berlaku');
        $exported = collect($json['rules'])->firstWhere('code', 'NAME_TOO_GENERIC');
        $this->assertSame([2, false, 'MAJOR'], [$exported['version'], $exported['is_enabled'], $exported['default_class']]);
        $this->assertNotEmpty($exported['description']);
        $this->assertArrayHasKey('condition', $exported);

        $this->actingAs(User::factory()->create(['role' => Role::Pentester]))->get(route('admin.rules.export'))->assertForbidden();
    }
}
