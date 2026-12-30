<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Ai\AiException;
use App\Services\Ai\EmbeddingEndpoint;
use App\Services\Ai\EmbeddingProvider;
use App\Services\Ai\OpenAiCompatibleClient;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Throwable;

/**
 * DESIGN 7.6, T-07: verifikasi kemampuan endpoint dan model AI sebelum dipakai.
 * Semua isi permintaan sintetis (tidak ada data laporan). Hasil disimpan di settings `ai.probe` dan dibaca oleh AiCapabilities.
 */
class AiProbe extends Command
{
    protected $signature = 'ai:probe
        {--embedding-model= : Model embedding yang diuji (default: AI_EMBEDDING_MODEL atau kandidat dari /models)}
        {--skip-context : Lewati uji batas konteks (menghemat token)}
        {--skip-rate : Lewati uji batas laju}';

    protected $description = 'Uji kemampuan endpoint AI: chat, JSON, vision, embedding, token, batas konteks, batas laju';

    /** Pola nama model embedding yang umum (bge, e5, gte, nomic, jina, mxbai, dll.). */
    private const EMBEDDING_NAME = '~embed|(^|[/_-])(bge|e5|gte)([/_-]|$)|nomic|jina|voyage|minilm|mpnet|mxbai|arctic-embed~i';

    /** @var array<string, array<string, mixed>> */
    private array $results = [];

    public function handle(AuditLogger $audit): int
    {
        $client = OpenAiCompatibleClient::fromConfig();
        $started = now();
        $this->info('ai:probe untuk model '.config('ai.model').' di '.parse_url((string) config('ai.base_url'), PHP_URL_HOST));
        if (str_starts_with(strtolower((string) config('ai.base_url')), 'http://')) {
            $this->warn('Endpoint memakai HTTP. Hanya untuk uji dengan data dummy (SEC-16). Uji ini tidak mengirim data laporan.');
        }

        $models = $this->step('models', 'Daftar model (/models)', function () use ($client) {
            $models = $client->listModels();

            return ['ok' => true, 'detail' => count($models).' model', 'models' => $models,
                'chat_model_listed' => in_array(config('ai.model'), $models, true)];
        });
        if (($models['code'] ?? null) === 'AI-CONFIG') {
            $this->error($models['detail']);

            return self::FAILURE;
        }

        $chat = $this->step('chat', 'Chat dasar', function () use ($client) {
            $r = $client->complete([['role' => 'user', 'content' => 'Balas hanya dengan satu kata: SIAP']], ['max_tokens' => 20, 'retries' => 1]);

            return ['ok' => str_contains(strtoupper($r->content), 'SIAP'), 'detail' => "{$r->durationMs} ms", 'ms' => $r->durationMs,
                'usage' => $r->totalTokens() !== null, 'prompt_tokens' => $r->promptTokens, 'model' => $r->model];
        });

        $sample = '{"finding_ref":"f1","checks":{"name":{"status":"sesuai","reason":"contoh"}},"needs_human_review":true,"confidence":0.5}';
        $this->step('json_prompt', 'Respons JSON (lewat instruksi)', function () use ($client, $sample) {
            $r = $client->complete([
                ['role' => 'system', 'content' => 'Jawab hanya dengan satu objek JSON yang valid tanpa teks lain.'],
                ['role' => 'user', 'content' => "Salin objek berikut apa adanya sebagai JSON: {$sample}"],
            ], ['max_tokens' => 200, 'retries' => 1]);
            $direct = json_decode($r->content, true);
            if (is_array($direct)) {
                return ['ok' => true, 'detail' => 'JSON langsung valid', 'mode' => 'direct'];
            }
            $extracted = preg_match('~\{.*\}~s', $r->content, $m) ? json_decode($m[0], true) : null;

            return is_array($extracted)
                ? ['ok' => true, 'detail' => 'Perlu parsing ulang (teks/kode di sekitar JSON)', 'mode' => 'extract']
                : ['ok' => false, 'detail' => 'Tidak menghasilkan JSON', 'mode' => 'fail'];
        });

        $this->step('json_mode', 'Mode JSON (response_format)', function () use ($client, $sample) {
            try {
                $r = $client->complete([
                    ['role' => 'system', 'content' => 'Jawab dalam JSON.'],
                    ['role' => 'user', 'content' => "Kembalikan objek JSON ini: {$sample}"],
                ], ['max_tokens' => 200, 'json_mode' => true, 'retries' => 1]);
            } catch (AiException $e) {
                if ($e->errorCode === 'AI-REJECTED') {
                    return ['ok' => false, 'detail' => 'Tidak didukung ('.$e->getMessage().')', 'supported' => false];
                }
                throw $e;
            }

            return ['ok' => is_array(json_decode($r->content, true)), 'detail' => is_array(json_decode($r->content, true)) ? 'Didukung' : 'Diterima, tetapi keluaran bukan JSON murni',
                'supported' => is_array(json_decode($r->content, true))];
        });

        $this->step('vision', 'Vision (gambar uji berisi kode acak)', function () use ($client) {
            $code = (string) random_int(100000, 999999);
            $png = $this->testImage($code);
            $r = $client->complete([['role' => 'user', 'content' => [
                ['type' => 'text', 'text' => 'Gambar ini berisi angka enam digit. Balas hanya dengan angka tersebut.'],
                ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,'.base64_encode($png)]],
            ]]], ['max_tokens' => 20, 'retries' => 1]);
            $read = str_contains(preg_replace('~\D~', '', $r->content), $code);

            return ['ok' => $read, 'detail' => $read ? 'Dapat membaca teks pada gambar' : 'Tidak dapat membaca kode pada gambar', 'supported' => $read];
        });

        $this->step('embedding', 'Embedding ('.EmbeddingEndpoint::resolve()['provider'].')', fn () => $this->probeEmbedding($models));

        $this->results['usage'] = ['label' => 'Penghitungan token (usage)', 'ok' => (bool) ($chat['usage'] ?? false),
            'detail' => ($chat['usage'] ?? false) ? 'Respons memuat usage' : 'Respons tidak memuat usage'];
        $this->line(sprintf('  %-45s %s', 'Penghitungan token (usage)', $this->results['usage']['detail']));

        $previous = (array) (Setting::get('ai.probe')['results'] ?? []);
        foreach (['context' => ['Batas konteks (bertahap)', 'probeContext'], 'rate' => ['Batas laju (5 permintaan berurutan)', 'probeRate']] as $key => [$label, $method]) {
            if (! $this->option('skip-'.$key)) {
                $this->step($key, $label, fn () => $this->{$method}($client));
            } elseif (isset($previous[$key])) {
                // Uji dilewati: hasil probe sebelumnya tetap dipakai dan ditandai.
                $this->results[$key] = ['from_previous' => true] + $previous[$key];
                $this->line(sprintf('  %-45s %s', $label, 'Dilewati, memakai hasil sebelumnya: '.($previous[$key]['detail'] ?? '-')));
            }
        }

        $summary = [
            'started_at' => $started->toIso8601String(),
            'finished_at' => now()->toIso8601String(),
            'model' => config('ai.model'),
            'host' => parse_url((string) config('ai.base_url'), PHP_URL_HOST),
            'https' => str_starts_with(strtolower((string) config('ai.base_url')), 'https://'),
            'results' => $this->results,
            'capabilities' => [
                'chat' => (bool) ($this->results['chat']['ok'] ?? false),
                'json_mode' => (bool) ($this->results['json_mode']['supported'] ?? false),
                'json_prompt' => $this->results['json_prompt']['mode'] ?? 'fail',
                'vision' => (bool) ($this->results['vision']['supported'] ?? false),
                'embedding_model' => $this->results['embedding']['model'] ?? null,
                'embedding_dimension' => $this->results['embedding']['dimension'] ?? null,
                'embedding_provider' => ($this->results['embedding']['model'] ?? null) ? EmbeddingEndpoint::resolve()['provider'] : null,
                'embedding_host' => parse_url(EmbeddingEndpoint::resolve()['base_url'], PHP_URL_HOST) ?: null,
                'usage' => (bool) ($chat['usage'] ?? false),
                'max_context_tokens' => $this->results['context']['max_tokens'] ?? null,
            ],
        ];
        unset($summary['results']['models']['models']);
        $summary['models'] = array_slice((array) ($models['models'] ?? []), 0, 200);
        Setting::put('ai.probe', $summary);
        $audit->log('ai.probed', 'Setting', after: ['model' => $summary['model'], 'capabilities' => $summary['capabilities']]);

        $this->newLine();
        $this->info('Rekomendasi .env berdasarkan hasil uji:');
        $c = $summary['capabilities'];
        $this->line('  AI_VISION_ENABLED='.($c['vision'] ? 'true' : 'false'));
        $this->line('  AI_EMBEDDING_PROVIDER='.EmbeddingEndpoint::resolve()['provider']);
        $this->line('  AI_EMBEDDING_MODEL='.($c['embedding_model'] ?? '').($c['embedding_model'] ? '' : '   (kosong: retrieval memakai FULLTEXT saja)'));
        $this->line('  AI_EMBEDDING_DIMENSION='.($c['embedding_dimension'] ?? ''));
        $this->line('  AI_MAX_CONTEXT_TOKENS='.($c['max_context_tokens'] ?? ''));
        $this->line('Hasil disimpan dan tampil di Admin > Status Sistem.');

        return $c['chat'] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Embedding diuji pada endpoint embedding yang dikonfigurasi (bisa berbeda dari endpoint chat).
     * Dua teks berbeda harus menghasilkan dua vektor berbeda: memastikan input tidak digabung menjadi satu vektor.
     *
     * @return array<string, mixed>
     */
    private function probeEmbedding(array $models): array
    {
        $endpoint = EmbeddingEndpoint::resolve();
        $make = fn (string $model) => EmbeddingEndpoint::make(['embedding_model' => $model, 'model' => $model, 'max_http_retries' => 1]);
        if ($endpoint['base_url'] === '' || ! $endpoint['api_key']) {
            return ['ok' => false, 'detail' => 'AI_EMBEDDING_BASE_URL atau AI_EMBEDDING_API_KEY belum diisi', 'model' => null];
        }

        // Kandidat dari daftar model endpoint embedding (endpoint chat bila sama).
        $listed = (array) ($models['models'] ?? []);
        if (! $endpoint['shares_chat']) {
            try {
                $client = $make((string) (config('ai.embedding_model') ?: 'x'));
                $listed = method_exists($client, 'listModels') ? $client->listModels() : [];
            } catch (AiException) {
                $listed = [];
            }
        }
        $candidates = array_values(array_unique(array_filter([
            $this->option('embedding-model'), config('ai.embedding_model'),
            ...array_filter($listed, fn ($m) => (bool) preg_match(self::EMBEDDING_NAME, $m)),
        ])));
        if (! $candidates) {
            return ['ok' => false, 'detail' => 'Tidak ada model embedding yang dikonfigurasi atau terdaftar', 'model' => null];
        }

        $errors = [];
        foreach (array_slice($candidates, 0, 4) as $model) {
            try {
                $vectors = $make($model)->embed(['uji embedding satu tentang kucing', 'uji embedding dua tentang laporan keamanan'], EmbeddingProvider::DOCUMENT);
                if (count($vectors) !== 2 || $vectors[0] === $vectors[1]) {
                    throw new AiException('AI-REJECTED', 'Dua teks tidak menghasilkan dua vektor berbeda');
                }
                $query = $make($model)->embed(['uji pencarian'], EmbeddingProvider::QUERY);
                if (count($query[0]) !== count($vectors[0])) {
                    throw new AiException('AI-REJECTED', 'Dimensi vektor query berbeda dari dokumen');
                }

                return ['ok' => true, 'detail' => "{$model}, dimensi ".count($vectors[0]), 'model' => $model, 'dimension' => count($vectors[0]),
                    'tried' => array_keys($errors)];
            } catch (AiException $e) {
                $errors[$model] = $e->getMessage();
            }
        }

        return ['ok' => false, 'detail' => 'Semua kandidat gagal: '.implode('; ', array_map(fn ($m, $e) => "{$m} ({$e})", array_keys($errors), $errors)), 'model' => null];
    }

    /** @return array<string, mixed> */
    private function step(string $key, string $label, \Closure $test): array
    {
        $this->output->write(sprintf('  %-45s ', $label));
        try {
            $result = $test();
        } catch (AiException $e) {
            $result = ['ok' => false, 'detail' => $e->getMessage(), 'code' => $e->errorCode, 'http_status' => $e->httpStatus];
        } catch (Throwable $e) {
            $result = ['ok' => false, 'detail' => class_basename($e).': '.mb_substr($e->getMessage(), 0, 150)];
        }
        $result['label'] = $label;
        $this->results[$key] = $result;
        $this->line(($result['ok'] ? '<info>OK</info>' : '<comment>GAGAL</comment>').'  '.$result['detail']);

        return $result;
    }

    /** Kirim teks pengisi yang makin panjang; catat panjang terbesar yang masih diterima. */
    private function probeContext(OpenAiCompatibleClient $client): array
    {
        $filler = 'Ini adalah teks pengisi uji batas konteks tanpa data laporan. ';
        $max = null;
        $chars = null;
        $last = null;
        foreach ([4000, 16000, 64000, 256000] as $size) {
            $text = str_repeat($filler, (int) ceil($size / strlen($filler)));
            try {
                $r = $client->complete([['role' => 'user', 'content' => $text."\nBalas hanya: OK"]], ['max_tokens' => 5, 'retries' => 1, 'timeout' => 120]);
                $max = $r->promptTokens ?? (int) round(strlen($text) / 4);
                $chars = strlen($text);
            } catch (AiException $e) {
                $last = $e->getMessage();
                break;
            }
        }

        return ['ok' => $max !== null, 'max_tokens' => $max, 'max_chars' => $chars,
            'detail' => $max ? "Diterima sampai ±{$max} token ({$chars} karakter)".($last ? "; berikutnya ditolak: {$last}" : '; batas atas belum tercapai') : 'Gagal: '.$last];
    }

    private function probeRate(OpenAiCompatibleClient $client): array
    {
        $codes = [];
        $times = [];
        for ($i = 0; $i < 5; $i++) {
            try {
                $r = $client->complete([['role' => 'user', 'content' => 'Balas: OK']], ['max_tokens' => 5, 'retries' => 0]);
                $codes[] = 200;
                $times[] = $r->durationMs;
            } catch (AiException $e) {
                $codes[] = $e->httpStatus ?? 0;
                if ($e->httpStatus === 429) {
                    return ['ok' => false, 'detail' => 'HTTP 429 pada permintaan ke-'.($i + 1).($e->retryAfter ? ", Retry-After {$e->retryAfter} s" : ''), 'codes' => $codes, 'retry_after' => $e->retryAfter];
                }
            }
        }
        $ok = count(array_filter($codes, fn ($c) => $c === 200));

        return ['ok' => $ok === 5, 'detail' => "{$ok}/5 berhasil tanpa 429".($times ? ', rata-rata '.(int) (array_sum($times) / count($times)).' ms' : ''), 'codes' => $codes];
    }

    private function testImage(string $code): string
    {
        $img = imagecreatetruecolor(360, 120);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        $black = imagecolorallocate($img, 0, 0, 0);
        $font = 'C:/Windows/Fonts/consola.ttf';
        if (function_exists('imagettftext') && is_file($font)) {
            imagettftext($img, 48, 0, 30, 85, $black, $font, $code);
        } else {
            $small = imagecreatetruecolor(90, 20);
            imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
            imagestring($small, 5, 15, 2, $code, imagecolorallocate($small, 0, 0, 0));
            imagecopyresized($img, $small, 0, 0, 0, 0, 360, 80, 90, 20);
            imagedestroy($small);
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }
}
