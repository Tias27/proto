<?php

namespace Tests\Feature\Ai;

use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\AiCapabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// DESIGN 7.6 (ai:probe), T-07, DESIGN 19.14 (Status Sistem). Endpoint AI dipalsukan.
class AiProbeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.base_url' => 'https://ai.test/v1', 'ai.api_key' => 'k', 'ai.model' => 'chat-uji', 'ai.retry_base_delay_ms' => 0,
            'ai.embedding_model' => null, 'ai.max_context_tokens' => null, 'ai.vision_enabled' => true]);
    }

    private bool $embeddingsOk = true;

    private bool $faked = false;

    /** Satu stub untuk seluruh tes; perilaku embedding diatur lewat properti (Http::fake menumpuk stub). */
    private function fakeEndpoint(bool $embeddings = true): void
    {
        $this->embeddingsOk = $embeddings;
        if ($this->faked) {
            return;
        }
        $this->faked = true;
        Http::fake(function (Request $req) {
            $url = $req->url();
            if (str_ends_with($url, '/models')) {
                return Http::response(['data' => [['id' => 'chat-uji'], ['id' => 'prod/bge-m3'], ['id' => 'lain']]]);
            }
            if (str_ends_with($url, '/embeddings')) {
                return $this->embeddingsOk
                    ? Http::response(['data' => array_map(fn ($i) => ['index' => $i, 'embedding' => array_fill(0, 8, 0.1 * ($i + 1))],
                        array_keys((array) ($req->data()['input'] ?? [])))])
                    : Http::response(['error' => ['message' => 'Insufficient balance']], 402);
            }
            $messages = $req['messages'];
            $last = end($messages)['content'];
            $content = match (true) {
                is_array($last) => 'Tidak terbaca', // endpoint palsu tidak dapat membaca gambar
                str_contains($last, 'SIAP') => 'SIAP',
                str_contains($last, 'JSON') || isset($req['response_format']) => '{"finding_ref":"f1"}',
                default => 'OK',
            };

            return Http::response(['model' => 'chat-uji', 'choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => (int) (strlen(json_encode($messages)) / 4), 'completion_tokens' => 2]]);
        });
    }

    public function test_probe_records_capabilities_without_sending_report_data(): void
    {
        $this->fakeEndpoint();
        $this->artisan('ai:probe', ['--skip-rate' => true])
            ->expectsOutputToContain('Chat dasar')
            ->expectsOutputToContain('AI_EMBEDDING_MODEL=prod/bge-m3')
            ->assertSuccessful();

        $probe = Setting::get('ai.probe');
        $this->assertTrue($probe['capabilities']['chat']);
        $this->assertTrue($probe['capabilities']['json_mode']);
        $this->assertFalse($probe['capabilities']['vision']);
        $this->assertSame('prod/bge-m3', $probe['capabilities']['embedding_model']);
        $this->assertSame(8, $probe['capabilities']['embedding_dimension']);
        $this->assertGreaterThan(1000, $probe['capabilities']['max_context_tokens']);
        $this->assertSame(['chat-uji', 'prod/bge-m3', 'lain'], $probe['models']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai.probed']);

        // Vision tidak aktif walaupun AI_VISION_ENABLED=true, karena belum terverifikasi.
        $this->assertFalse(app(AiCapabilities::class)->vision());
    }

    public function test_embedding_failure_means_fulltext_only_and_skipped_tests_keep_previous_results(): void
    {
        $this->fakeEndpoint(embeddings: true);
        $this->artisan('ai:probe')->assertSuccessful();
        $context = Setting::get('ai.probe')['capabilities']['max_context_tokens'];

        $this->fakeEndpoint(embeddings: false);
        $this->artisan('ai:probe', ['--skip-context' => true, '--skip-rate' => true])
            ->expectsOutputToContain('kosong: retrieval memakai FULLTEXT saja')->assertSuccessful();

        $probe = Setting::get('ai.probe');
        $this->assertNull($probe['capabilities']['embedding_model']);
        $this->assertStringContainsString('402', $probe['results']['embedding']['detail']);
        $this->assertSame($context, $probe['capabilities']['max_context_tokens']);
        $this->assertTrue($probe['results']['context']['from_previous']);
        $this->assertFalse(app(AiCapabilities::class)->embeddingsEnabled());
    }

    public function test_probe_refuses_http_endpoint_when_not_allowed(): void
    {
        config(['ai.base_url' => 'http://ai.test/v1', 'ai.allow_insecure_http' => false]);
        Http::fake();

        $this->artisan('ai:probe')->expectsOutputToContain('tanpa HTTPS ditolak')->assertFailed();
        Http::assertNothingSent();
        $this->assertNull(Setting::get('ai.probe'));
    }

    public function test_capabilities_combine_env_and_probe(): void
    {
        $caps = app(AiCapabilities::class);
        $this->assertFalse($caps->probed());
        $this->assertNull($caps->maxContextTokens());

        Setting::put('ai.probe', ['finished_at' => now()->toIso8601String(), 'results' => [],
            'capabilities' => ['chat' => true, 'vision' => true, 'json_mode' => true, 'embedding_model' => null, 'max_context_tokens' => 50000]]);
        $this->assertTrue($caps->vision());
        $this->assertSame(50000, $caps->maxContextTokens());

        config(['ai.vision_enabled' => false, 'ai.max_context_tokens' => 8000, 'ai.embedding_model' => 'embed-x']);
        $this->assertFalse($caps->vision());
        $this->assertSame(8000, $caps->maxContextTokens());
        $this->assertTrue($caps->embeddingUnverified());
    }

    public function test_system_page_is_admin_only_and_shows_probe(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertSee('ai:probe belum pernah dijalankan');

        Setting::put('ai.probe', ['finished_at' => now()->toIso8601String(),
            'results' => ['chat' => ['label' => 'Chat dasar', 'ok' => true, 'detail' => '120 ms']],
            'capabilities' => ['chat' => true, 'vision' => false, 'json_mode' => true, 'embedding_model' => null, 'max_context_tokens' => 52000]]);
        $this->actingAs($admin)->get('/admin/system')->assertOk()
            ->assertSee('Chat dasar')->assertSee('Retrieval memakai FULLTEXT saja.')->assertSee('52.000 token');

        config(['ai.base_url' => 'http://ai.test/v1']);
        $this->actingAs($admin)->get('/admin/system')->assertSee('Endpoint AI memakai HTTP');

        $this->actingAs($admin)->from('/admin/system')->post('/admin/system/tools')->assertRedirect('/admin/system');
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.tools_checked']);

        foreach ([User::factory()->pentester()->create(), User::factory()->reviewer()->create()] as $user) {
            $this->actingAs($user)->get('/admin/system')->assertForbidden();
            $this->actingAs($user)->post('/admin/system/tools')->assertForbidden();
        }
    }
}
