<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * DESIGN 7.2: `POST {AI_BASE_URL}/chat/completions` dan `/embeddings` dengan pola OpenAI.
 * - SEC-08/SEC-16: HTTPS wajib. HTTP hanya bila AI_ALLOW_INSECURE_HTTP=true di luar production (uji dengan data dummy).
 * - ERR-05: koneksi gagal, timeout, 5xx, dan 429 diulang dengan jeda bertingkat sampai batas, lalu AiException.
 * - DESIGN 7.7: log hanya ID, operasi, model, ukuran, hash, durasi, status. API key, prompt, dan respons tidak dicatat.
 */
class OpenAiCompatibleClient implements AiChatClient, EmbeddingProvider
{
    private ?int $dimension = null;

    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self((array) config('ai'));
    }

    public function modelName(): string
    {
        return (string) $this->config['model'];
    }

    public function complete(array $messages, array $options = []): AiResponse
    {
        $payload = ['model' => $this->modelName(), 'messages' => $messages];
        if (isset($options['max_tokens'])) {
            $payload['max_tokens'] = $options['max_tokens'];
        }
        $payload['temperature'] = $options['temperature'] ?? 0;
        if (! empty($options['json_mode'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        [$json, $ms, $attempts] = $this->post('chat/completions', $payload, $options);
        $choice = $json['choices'][0] ?? null;
        $content = $choice['message']['content'] ?? null;
        if (is_array($content)) {
            // Sebagian penyedia mengembalikan konten sebagai daftar bagian.
            $content = implode('', array_map(fn ($p) => is_array($p) ? (string) ($p['text'] ?? '') : (string) $p, $content));
        }
        if (! is_string($content)) {
            throw new AiException('AI-REJECTED', 'Respons chat tidak memuat choices[0].message.content.');
        }

        return new AiResponse(
            content: $content,
            model: (string) ($json['model'] ?? $this->modelName()),
            promptTokens: isset($json['usage']['prompt_tokens']) ? (int) $json['usage']['prompt_tokens'] : null,
            completionTokens: isset($json['usage']['completion_tokens']) ? (int) $json['usage']['completion_tokens'] : null,
            finishReason: $choice['finish_reason'] ?? null,
            durationMs: $ms,
            attempts: $attempts,
        );
    }

    public function embed(array $texts): array
    {
        if ($texts === []) {
            return [];
        }
        [$json] = $this->post('embeddings', ['model' => $this->embeddingModel(), 'input' => array_values($texts)]);
        $rows = $json['data'] ?? null;
        if (! is_array($rows) || count($rows) !== count($texts)) {
            throw new AiException('AI-REJECTED', 'Respons embedding tidak sesuai jumlah input.');
        }
        usort($rows, fn ($a, $b) => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));
        $vectors = [];
        foreach ($rows as $row) {
            $vector = $row['embedding'] ?? null;
            if (! is_array($vector) || $vector === []) {
                throw new AiException('AI-REJECTED', 'Respons embedding tidak memuat vektor.');
            }
            $vectors[] = array_map('floatval', $vector);
        }
        $this->dimension = count($vectors[0]);

        return $vectors;
    }

    public function dimension(): int
    {
        return $this->dimension ?? (int) ($this->config['embedding_dimension'] ?? 0);
    }

    /** GET /models: daftar model yang dilayani endpoint (untuk ai:probe). @return list<string> */
    public function listModels(): array
    {
        $this->guard();
        try {
            $response = $this->http(15)->get($this->url('models'));
        } catch (ConnectionException $e) {
            throw new AiException('ERR-05', 'Endpoint AI tidak dapat dijangkau.');
        }
        if (! $response->successful()) {
            throw $this->failure($response);
        }

        return array_values(array_filter(array_map(fn ($m) => is_array($m) ? ($m['id'] ?? null) : null, (array) $response->json('data'))));
    }

    private function embeddingModel(): string
    {
        $model = $this->config['embedding_model'] ?? null;
        if (! $model) {
            throw new AiException('AI-CONFIG', 'AI_EMBEDDING_MODEL belum diisi.');
        }

        return (string) $model;
    }

    /** @return array{0: array<string, mixed>, 1: int, 2: int} */
    private function post(string $path, array $payload, array $options = []): array
    {
        $this->guard();
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $id = (string) Str::uuid();
        $maxRetries = (int) ($options['retries'] ?? $this->config['max_http_retries'] ?? 3);
        $timeout = (int) ($options['timeout'] ?? $this->config['timeout'] ?? 60);
        $start = hrtime(true);
        $attempt = 0;

        while (true) {
            $attempt++;
            $status = null;
            $error = null;
            try {
                $response = $this->http($timeout)->withBody($body, 'application/json')->post($this->url($path));
                $status = $response->status();
                if ($response->successful()) {
                    $json = $response->json();
                    if (! is_array($json)) {
                        throw new AiException('AI-REJECTED', 'Respons AI bukan JSON.', $status);
                    }
                    $this->log($id, $path, $body, $start, $status, $attempt);

                    return [$json, $this->elapsed($start), $attempt];
                }
                $error = $this->failure($response);
            } catch (ConnectionException $e) {
                $error = new AiException('ERR-05', 'Endpoint AI tidak dapat dijangkau atau melewati batas waktu.');
            }

            $retryable = $error->errorCode === 'ERR-05';
            if (! $retryable || $attempt > $maxRetries) {
                $this->log($id, $path, $body, $start, $status, $attempt, $error->errorCode);
                throw $error;
            }
            $delay = (int) ($this->config['retry_base_delay_ms'] ?? 2000) * (2 ** ($attempt - 1));
            if ($error->retryAfter) {
                $delay = max($delay, min($error->retryAfter, 60) * 1000);
            }
            usleep($delay * 1000);
        }
    }

    private function failure(Response $response): AiException
    {
        $status = $response->status();
        // Pesan penyedia dipotong dan disaring dari API key; isi permintaan tidak pernah disertakan.
        $detail = $response->json('error.message') ?? $response->json('error.code') ?? $response->json('message') ?? '';
        $detail = is_string($detail) ? $this->redact(mb_substr($detail, 0, 200)) : '';
        $retryAfter = is_numeric($response->header('Retry-After')) ? (int) $response->header('Retry-After') : null;
        $code = ($status === 429 || $status >= 500) ? 'ERR-05' : 'AI-REJECTED';

        return new AiException($code, "HTTP {$status}".($detail !== '' ? ": {$detail}" : ''), $status, $retryAfter);
    }

    /** SEC-08, SEC-16, PRD 21.3: tolak endpoint tanpa HTTPS kecuali diizinkan eksplisit di luar production. */
    private function guard(): void
    {
        $base = (string) ($this->config['base_url'] ?? '');
        if ($base === '' || empty($this->config['api_key'])) {
            throw new AiException('AI-CONFIG', 'AI_BASE_URL atau AI_API_KEY belum diisi.');
        }
        $scheme = strtolower((string) parse_url($base, PHP_URL_SCHEME));
        if ($scheme === 'https') {
            return;
        }
        if ($scheme === 'http' && ! empty($this->config['allow_insecure_http']) && ! app()->isProduction()) {
            return;
        }
        throw new AiException('AI-CONFIG', 'Endpoint AI tanpa HTTPS ditolak (SEC-08). HTTP hanya untuk uji dengan data dummy dan AI_ALLOW_INSECURE_HTTP=true di luar production.');
    }

    private function http(int $timeout): PendingRequest
    {
        return Http::withToken((string) $this->config['api_key'])
            ->acceptJson()
            ->connectTimeout(min(10, $timeout))
            ->timeout($timeout);
    }

    private function url(string $path): string
    {
        return rtrim((string) $this->config['base_url'], '/').'/'.$path;
    }

    private function redact(string $text): string
    {
        $key = (string) ($this->config['api_key'] ?? '');

        return $key !== '' ? str_replace($key, '***', $text) : $text;
    }

    private function elapsed(int $start): int
    {
        return (int) ((hrtime(true) - $start) / 1_000_000);
    }

    private function log(string $id, string $path, string $body, int $start, ?int $status, int $attempts, ?string $error = null): void
    {
        Log::info('ai.request', array_filter([
            'id' => $id, 'op' => $path, 'model' => $path === 'embeddings' ? ($this->config['embedding_model'] ?? null) : $this->modelName(),
            'bytes' => strlen($body), 'sha256' => hash('sha256', $body), 'ms' => $this->elapsed($start),
            'status' => $status, 'attempts' => $attempts, 'error' => $error,
        ], fn ($v) => $v !== null));
    }
}
