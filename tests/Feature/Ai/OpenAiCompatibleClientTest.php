<?php

namespace Tests\Feature\Ai;

use App\Services\Ai\AiChatClient;
use App\Services\Ai\AiException;
use App\Services\Ai\EmbeddingProvider;
use App\Services\Ai\OpenAiCompatibleClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// DESIGN 7.2, 7.7, SEC-07, SEC-08, SEC-16, ERR-05. Semua panggilan HTTP dipalsukan.
class OpenAiCompatibleClientTest extends TestCase
{
    private const KEY = 'kunci-rahasia-uji-123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.base_url' => 'https://ai.test/v1', 'ai.api_key' => self::KEY, 'ai.model' => 'model-uji',
            'ai.retry_base_delay_ms' => 0, 'ai.max_http_retries' => 2, 'ai.allow_insecure_http' => false, 'ai.embedding_model' => 'embed-uji']);
    }

    private function chatOk(string $content = '{"ok":true}'): array
    {
        return ['model' => 'model-uji', 'choices' => [['message' => ['role' => 'assistant', 'content' => $content], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 5]];
    }

    public function test_complete_sends_openai_request_and_parses_response(): void
    {
        Http::fake(['ai.test/v1/chat/completions' => Http::response($this->chatOk())]);

        $r = app(AiChatClient::class)->complete([['role' => 'user', 'content' => 'halo']], ['json_mode' => true, 'max_tokens' => 50]);

        $this->assertSame('{"ok":true}', $r->content);
        $this->assertSame(17, $r->totalTokens());
        $this->assertSame('stop', $r->finishReason);
        Http::assertSent(fn (Request $req) => $req->url() === 'https://ai.test/v1/chat/completions'
            && $req->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $req['model'] === 'model-uji' && $req['response_format'] === ['type' => 'json_object']
            && $req['max_tokens'] === 50 && $req['temperature'] === 0);
    }

    public function test_server_errors_and_rate_limits_are_retried(): void
    {
        Http::fake(['ai.test/*' => Http::sequence()->push('', 500)->push(['error' => ['message' => 'pelan']], 429)->push($this->chatOk())]);

        $r = app(AiChatClient::class)->complete([['role' => 'user', 'content' => 'x']]);

        $this->assertSame(3, $r->attempts);
        Http::assertSentCount(3);
    }

    public function test_gives_up_with_err05_after_retry_limit(): void
    {
        Http::fake(['ai.test/*' => Http::response('', 503)]);

        try {
            app(AiChatClient::class)->complete([['role' => 'user', 'content' => 'x']]);
            $this->fail('Harus gagal');
        } catch (AiException $e) {
            $this->assertSame('ERR-05', $e->errorCode);
            $this->assertSame(503, $e->httpStatus);
            $this->assertSame('Layanan validasi AI sedang tidak tersedia. Laporan akan diproses ulang.', $e->userMessage());
        }
        Http::assertSentCount(3); // 1 + 2 retry
    }

    public function test_connection_failure_is_err05(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28'));

        $this->expectExceptionObject(new AiException('ERR-05', 'Endpoint AI tidak dapat dijangkau atau melewati batas waktu.'));
        app(AiChatClient::class)->complete([['role' => 'user', 'content' => 'x']], ['retries' => 0]);
    }

    public function test_client_errors_are_not_retried(): void
    {
        Http::fake(['ai.test/*' => Http::response(['error' => ['message' => 'model tidak dikenal']], 400)]);

        try {
            app(AiChatClient::class)->complete([['role' => 'user', 'content' => 'x']]);
            $this->fail('Harus gagal');
        } catch (AiException $e) {
            $this->assertSame('AI-REJECTED', $e->errorCode);
            $this->assertSame('HTTP 400: model tidak dikenal', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_http_endpoint_is_refused_unless_explicitly_allowed_outside_production(): void
    {
        Http::fake(['*' => Http::response($this->chatOk())]);
        config(['ai.base_url' => 'http://ai.test/v1']);

        try {
            app(AiChatClient::class)->complete([['role' => 'user', 'content' => 'x']]);
            $this->fail('HTTP harus ditolak');
        } catch (AiException $e) {
            $this->assertSame('AI-CONFIG', $e->errorCode);
        }
        Http::assertNothingSent();

        config(['ai.allow_insecure_http' => true]);
        app(AiChatClient::class)->complete([['role' => 'user', 'content' => 'x']]);
        Http::assertSentCount(1);

        // Di production HTTP selalu ditolak, walaupun diizinkan di .env (PRD 21.3).
        $this->app['env'] = 'production';
        $this->expectException(AiException::class);
        app(AiChatClient::class)->complete([['role' => 'user', 'content' => 'x']]);
    }

    public function test_api_key_and_content_never_reach_logs_or_errors(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.json_encode($e->context);
        });
        Http::fake(['ai.test/*' => Http::sequence()
            ->push($this->chatOk('jawaban rahasia'))
            ->push(['error' => ['message' => 'Invalid key '.self::KEY]], 401)]);
        $client = app(AiChatClient::class);

        $client->complete([['role' => 'user', 'content' => 'isi prompt rahasia']]);
        try {
            $client->complete([['role' => 'user', 'content' => 'isi prompt rahasia']]);
        } catch (AiException $e) {
            $this->assertStringNotContainsString(self::KEY, $e->getMessage());
            $this->assertStringContainsString('***', $e->getMessage());
        }

        $all = implode("\n", $logged);
        $this->assertStringContainsString('ai.request', $all);
        foreach ([self::KEY, 'isi prompt rahasia', 'jawaban rahasia'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }

    public function test_embeddings_are_ordered_by_index(): void
    {
        Http::fake(['ai.test/v1/embeddings' => Http::response(['data' => [
            ['index' => 1, 'embedding' => [0.0, 1.0, 0.0]],
            ['index' => 0, 'embedding' => [1.0, 0.0, 0.0]],
        ]])]);
        $provider = app(EmbeddingProvider::class);

        $vectors = $provider->embed(['a', 'b']);

        $this->assertSame([[1.0, 0.0, 0.0], [0.0, 1.0, 0.0]], $vectors);
        $this->assertSame(3, $provider->dimension());
        Http::assertSent(fn (Request $req) => $req['model'] === 'embed-uji' && $req['input'] === ['a', 'b']);
    }

    public function test_embedding_without_model_is_config_error(): void
    {
        config(['ai.embedding_model' => null]);
        Http::fake();

        $this->expectExceptionObject(new AiException('AI-CONFIG', 'AI_EMBEDDING_MODEL belum diisi.'));
        try {
            OpenAiCompatibleClient::fromConfig()->embed(['a']);
        } finally {
            Http::assertNothingSent();
        }
    }
}
