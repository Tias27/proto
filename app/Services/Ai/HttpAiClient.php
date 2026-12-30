<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Transport HTTP bersama untuk semua adapter AI (chat dan embedding).
 * - SEC-08/SEC-16: HTTPS wajib. HTTP hanya bila AI_ALLOW_INSECURE_HTTP=true di luar production (uji dengan data dummy).
 * - ERR-05: koneksi gagal, timeout, 5xx, dan 429 diulang dengan jeda bertingkat sampai batas, lalu AiException.
 * - DESIGN 7.7: log hanya ID, operasi, model, ukuran, hash, durasi, status. API key, prompt, dan respons tidak dicatat.
 *
 * Kunci config: base_url, api_key, allow_insecure_http, max_http_retries, timeout, retry_base_delay_ms.
 */
abstract class HttpAiClient
{
    public function __construct(protected readonly array $config) {}

    /** Header autentikasi penyedia. */
    abstract protected function authenticate(PendingRequest $request): PendingRequest;

    /** Nama variabel .env untuk pesan konfigurasi. */
    protected function envPrefix(): string
    {
        return 'AI';
    }

    /** @return array{0: array<string, mixed>, 1: int, 2: int} [json, durasi ms, jumlah percobaan] */
    protected function post(string $path, array $payload, array $options = [], ?string $logModel = null): array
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
            try {
                $response = $this->http($timeout)->withBody($body, 'application/json')->post($this->url($path));
                $status = $response->status();
                if ($response->successful()) {
                    $json = $response->json();
                    if (! is_array($json)) {
                        throw new AiException('AI-REJECTED', 'Respons AI bukan JSON.', $status);
                    }
                    $this->log($id, $path, $logModel, $body, $start, $status, $attempt);

                    return [$json, $this->elapsed($start), $attempt];
                }
                $error = $this->failure($response);
            } catch (ConnectionException $e) {
                $error = self::connectionError($e);
            }

            if ($error->errorCode !== 'ERR-05' || $attempt > $maxRetries) {
                $this->log($id, $path, $logModel, $body, $start, $status, $attempt, $error->errorCode);
                throw $error;
            }
            $delay = (int) ($this->config['retry_base_delay_ms'] ?? 2000) * (2 ** ($attempt - 1));
            if ($error->retryAfter) {
                $delay = max($delay, min($error->retryAfter, 60) * 1000);
            }
            usleep($delay * 1000);
        }
    }

    /** GET sederhana tanpa retry (untuk ai:probe). @return array<string, mixed> */
    protected function getJson(string $path): array
    {
        $this->guard();
        try {
            $response = $this->http(15)->get($this->url($path));
        } catch (ConnectionException $e) {
            throw self::connectionError($e);
        }
        if (! $response->successful()) {
            throw $this->failure($response);
        }

        return (array) $response->json();
    }

    /** Kegagalan sertifikat dibedakan dari jaringan agar penyebabnya terlihat di ai:probe. */
    private static function connectionError(ConnectionException $e): AiException
    {
        if (preg_match('/cURL error (60|77)\b/', $e->getMessage())) {
            return new AiException('AI-CONFIG', 'Sertifikat HTTPS endpoint tidak dapat diverifikasi: isi AI_CA_BUNDLE dengan path file CA bundle.');
        }

        return new AiException('ERR-05', 'Endpoint AI tidak dapat dijangkau atau melewati batas waktu.');
    }

    protected function failure(Response $response): AiException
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
    protected function guard(): void
    {
        $base = (string) ($this->config['base_url'] ?? '');
        if ($base === '' || empty($this->config['api_key'])) {
            throw new AiException('AI-CONFIG', $this->envPrefix().'_BASE_URL atau '.$this->envPrefix().'_API_KEY belum diisi.');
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
        $request = $this->authenticate(Http::acceptJson())
            ->connectTimeout(min(10, $timeout))
            ->timeout($timeout);
        $bundle = $this->config['ca_bundle'] ?? null;
        if ($bundle) {
            if (! is_file($bundle)) {
                throw new AiException('AI-CONFIG', 'AI_CA_BUNDLE menunjuk file yang tidak ada.');
            }
            $request->withOptions(['verify' => $bundle]);
        }

        return $request;
    }

    private function url(string $path): string
    {
        return rtrim((string) $this->config['base_url'], '/').'/'.$path;
    }

    protected function redact(string $text): string
    {
        $key = (string) ($this->config['api_key'] ?? '');

        return $key !== '' ? str_replace($key, '***', $text) : $text;
    }

    private function elapsed(int $start): int
    {
        return (int) ((hrtime(true) - $start) / 1_000_000);
    }

    private function log(string $id, string $path, ?string $model, string $body, int $start, ?int $status, int $attempts, ?string $error = null): void
    {
        Log::info('ai.request', array_filter([
            'id' => $id, 'op' => $path, 'model' => $model,
            'bytes' => strlen($body), 'sha256' => hash('sha256', $body), 'ms' => $this->elapsed($start),
            'status' => $status, 'attempts' => $attempts, 'error' => $error,
        ], fn ($v) => $v !== null));
    }
}
