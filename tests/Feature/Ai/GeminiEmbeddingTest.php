<?php

namespace Tests\Feature\Ai;

use App\Enums\Role;
use App\Models\KbChunkEmbedding;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\AiCapabilities;
use App\Services\Ai\AiException;
use App\Services\Ai\EmbeddingEndpoint;
use App\Services\Ai\EmbeddingProvider;
use App\Services\Ai\GeminiEmbeddingClient;
use App\Services\Ai\OpenAiCompatibleClient;
use App\Services\Kb\KbService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Embedding lewat API terpisah: Gemini API (Google AI Studio), endpoint native batchEmbedContents. Endpoint dipalsukan.
class GeminiEmbeddingTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'gemini-key-rahasia-uji';

    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-2:batchEmbedContents';

    /** @var list<Request> */
    private array $sent = [];

    private int $failFirst = 0;

    /** Pengganti respons bawaan; Http::fake menumpuk stub, jadi hanya ada satu stub di setUp. */
    private ?\Closure $responder = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.embedding_provider' => 'gemini', 'ai.embedding_base_url' => '', 'ai.embedding_api_key' => self::KEY,
            'ai.embedding_model' => 'gemini-embedding-2', 'ai.embedding_dimension' => null, 'ai.retry_base_delay_ms' => 0, 'ai.max_http_retries' => 2]);
        Http::fake(function (Request $req) {
            $this->sent[] = $req;
            if ($this->responder) {
                return ($this->responder)($req);
            }
            if (str_contains($req->url(), '/models?')) {
                return Http::response(['models' => [['name' => 'models/gemini-2.5-flash'], ['name' => 'models/gemini-embedding-2'], ['name' => 'models/gemini-embedding-001']]]);
            }
            if ($this->failFirst-- > 0) {
                return Http::response(['error' => ['code' => 429, 'message' => 'Resource exhausted', 'status' => 'RESOURCE_EXHAUSTED']], 429);
            }
            $dim = $req->data()['requests'][0]['output_dimensionality'] ?? 6;

            return Http::response(['embeddings' => array_map(fn ($i) => ['values' => array_map(fn ($d) => ($i + 1) / ($d + 1), range(0, $dim - 1))],
                array_keys($req->data()['requests'] ?? []))]);
        });
    }

    public function test_batch_request_sends_one_item_per_text_with_retrieval_prefixes(): void
    {
        config(['ai.embedding_dimension' => 768]);
        $client = app(EmbeddingProvider::class);
        $this->assertInstanceOf(GeminiEmbeddingClient::class, $client);

        $vectors = $client->embed(['isi satu', 'isi dua'], EmbeddingProvider::DOCUMENT, ['Standar > Bab', null]);
        $query = $client->embed(['cari skor'], EmbeddingProvider::QUERY);

        $req = $this->sent[0];
        $this->assertSame(self::URL, $req->url());
        $this->assertSame([self::KEY], $req->header('x-goog-api-key'));
        $this->assertFalse($req->hasHeader('Authorization'), 'key hanya di header x-goog-api-key');
        $items = $req->data()['requests'];
        $this->assertCount(2, $items, 'setiap teks menjadi item terpisah (tidak digabung)');
        $this->assertSame('models/gemini-embedding-2', $items[0]['model']);
        $this->assertSame([['text' => 'title: Standar > Bab | text: isi satu']], $items[0]['content']['parts']);
        $this->assertSame('title: none | text: isi dua', $items[1]['content']['parts'][0]['text']);
        $this->assertSame(768, $items[0]['output_dimensionality']);
        $this->assertArrayNotHasKey('task_type', $items[0], 'task_type tidak didukung gemini-embedding-2');
        $this->assertSame('task: search result | query: cari skor', $this->sent[1]->data()['requests'][0]['content']['parts'][0]['text']);

        $this->assertCount(2, $vectors);
        $this->assertCount(768, $vectors[0]);
        $this->assertNotEquals($vectors[0], $vectors[1]);
        $this->assertCount(1, $query);
        $this->assertSame('gemini-embedding-2', $client->modelName());
        $this->assertSame(768, $client->dimension());
    }

    public function test_rate_limit_is_retried_and_key_never_logged(): void
    {
        $this->failFirst = 1;
        $logFile = storage_path('logs/gemini-test.log');
        File::delete($logFile);
        config(['logging.channels.single.path' => $logFile, 'logging.default' => 'single']);

        $this->assertCount(1, app(EmbeddingProvider::class)->embed(['teks rahasia dokumen']));
        $this->assertCount(2, $this->sent, '429 diulang (ERR-05)');

        $log = (string) @file_get_contents($logFile);
        $this->assertStringContainsString('ai.request', $log);
        $this->assertStringNotContainsString(self::KEY, $log);
        $this->assertStringNotContainsString('teks rahasia dokumen', $log);
        File::delete($logFile);
    }

    public function test_mismatched_vector_count_is_rejected(): void
    {
        $this->responder = fn () => Http::response(['embeddings' => [['values' => [0.1, 0.2]]]]);

        try {
            app(EmbeddingProvider::class)->embed(['a', 'b']);
            $this->fail('AiException tidak dilempar');
        } catch (AiException $e) {
            $this->assertSame('AI-REJECTED', $e->errorCode);
        }
    }

    public function test_chat_key_is_never_reused_for_another_host(): void
    {
        config(['ai.base_url' => 'https://chat.test/v1', 'ai.api_key' => 'chat-key']);

        config(['ai.embedding_api_key' => null]);
        $this->assertNull(EmbeddingEndpoint::resolve()['api_key'], 'gemini tanpa key sendiri');
        $this->assertNull(app(AiCapabilities::class)->embeddingModel(), 'embedding dianggap belum dikonfigurasi');

        config(['ai.embedding_provider' => 'openai', 'ai.embedding_base_url' => 'https://embed.lain.test/v1']);
        $this->assertNull(EmbeddingEndpoint::resolve()['api_key'], 'host openai lain tanpa key sendiri');

        config(['ai.embedding_base_url' => '']);
        $e = EmbeddingEndpoint::resolve();
        $this->assertTrue($e['shares_chat']);
        $this->assertSame(['https://chat.test/v1', 'chat-key'], [$e['base_url'], $e['api_key']], 'perilaku lama: endpoint chat yang sama');
        $this->assertInstanceOf(OpenAiCompatibleClient::class, app(EmbeddingProvider::class));
        $this->assertSame('gemini-embedding-2', app(EmbeddingProvider::class)->modelName(), 'nama model embedding, bukan model chat');

        config(['ai.embedding_provider' => 'gemini', 'ai.embedding_api_key' => self::KEY]);
        $this->assertSame(GeminiEmbeddingClient::DEFAULT_BASE_URL, EmbeddingEndpoint::resolve()['base_url']);
        $this->assertSame('generativelanguage.googleapis.com', app(AiCapabilities::class)->embeddingHost());
        $this->assertTrue(app(AiCapabilities::class)->embeddingHttps());
    }

    public function test_kb_ingest_stores_gemini_vectors_under_embedding_model_name(): void
    {
        Storage::fake('local');
        config(['ai.base_url' => 'http://chat-http.test/v1', 'ai.allow_insecure_http' => true]);
        $admin = User::factory()->create(['role' => Role::Admin]);
        $path = tempnam(sys_get_temp_dir(), 'kb');
        file_put_contents($path, "# Bab\n\nIsi standar asli.\n\n# Bab Dua\n\nIsi lain.");

        $kb = app(KbService::class);
        $version = $kb->createDocument($admin, ['title' => 'Standar Asli', 'category' => 'naming', 'effective_date' => '2026-01-01'],
            $path, 'standar.txt', $kb->inspect($path, 'standar.txt'))->refresh();
        @unlink($path);

        // Endpoint chat HTTP tidak relevan: gerbang SEC-16 memeriksa endpoint embedding (HTTPS).
        $this->assertSame('active', $version->status);
        $this->assertSame('complete', $version->embedding_status);
        $this->assertSame('gemini-embedding-2', $version->embedding_model);
        $this->assertSame(['gemini-embedding-2'], KbChunkEmbedding::distinct()->pluck('model')->all());
        $this->assertStringStartsWith('title: Standar Asli > Bab | text: ', $this->sent[0]->data()['requests'][0]['content']['parts'][0]['text']);
    }

    public function test_probe_uses_embedding_endpoint_and_records_provider(): void
    {
        config(['ai.base_url' => 'https://chat.test/v1', 'ai.api_key' => 'chat-key', 'ai.model' => 'chat-uji']);
        $this->responder = function (Request $req) {
            $url = $req->url();

            return match (true) {
                str_starts_with($url, 'https://chat.test/v1/models') => Http::response(['data' => [['id' => 'chat-uji']]]),
                str_starts_with($url, 'https://chat.test/') => Http::response(['choices' => [['message' => ['content' => 'SIAP']]]]),
                str_contains($url, '/models?') => Http::response(['models' => [['name' => 'models/gemini-embedding-2']]]),
                default => Http::response(['embeddings' => array_map(fn ($i) => ['values' => [$i + 1.0, 2.0, 3.0]], array_keys($req->data()['requests']))]),
            };
        };

        $this->artisan('ai:probe', ['--skip-context' => true, '--skip-rate' => true])->assertExitCode(0)
            ->expectsOutputToContain('AI_EMBEDDING_PROVIDER=gemini');

        $probe = Setting::get('ai.probe');
        $this->assertSame('gemini-embedding-2', $probe['capabilities']['embedding_model']);
        $this->assertSame('gemini', $probe['capabilities']['embedding_provider']);
        $this->assertSame('generativelanguage.googleapis.com', $probe['capabilities']['embedding_host']);
        $this->assertSame(3, $probe['capabilities']['embedding_dimension']);
        foreach ($this->sent as $req) {
            if (str_contains($req->url(), 'googleapis')) {
                $this->assertFalse($req->hasHeader('Authorization'), 'key chat tidak dikirim ke Google');
                $this->assertSame([self::KEY], $req->header('x-goog-api-key'));
            }
        }
        $this->assertFalse(app(AiCapabilities::class)->embeddingUnverified());
    }
}
