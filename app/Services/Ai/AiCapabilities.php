<?php

namespace App\Services\Ai;

use App\Models\Setting;

/**
 * DESIGN 7.1 dan 7.6, T-07: kemampuan AI yang berlaku = konfigurasi .env yang sudah terverifikasi oleh ai:probe.
 * - Vision hanya aktif bila AI_VISION_ENABLED=true DAN ai:probe membuktikan vision berfungsi.
 * - Embedding hanya bila AI_EMBEDDING_MODEL diisi; tanpa itu retrieval memakai FULLTEXT saja (keputusan pengguna).
 * - Batas konteks: AI_MAX_CONTEXT_TOKENS, atau hasil uji ai:probe bila kosong.
 */
class AiCapabilities
{
    /** @return array<string, mixed>|null */
    public function probe(): ?array
    {
        $probe = Setting::get('ai.probe');

        return is_array($probe) ? $probe : null;
    }

    public function probed(): bool
    {
        return $this->probe() !== null;
    }

    public function vision(): bool
    {
        return (bool) config('ai.vision_enabled') && (bool) ($this->probe()['capabilities']['vision'] ?? false);
    }

    public function jsonMode(): bool
    {
        return (bool) ($this->probe()['capabilities']['json_mode'] ?? false);
    }

    /** Model embedding yang dipakai, atau null bila embedding belum lengkap dikonfigurasi (model, endpoint, key). */
    public function embeddingModel(): ?string
    {
        $endpoint = EmbeddingEndpoint::resolve();
        if ($endpoint['base_url'] === '' || ! $endpoint['api_key']) {
            return null;
        }

        return config('ai.embedding_model') ?: null;
    }

    public function embeddingProvider(): string
    {
        return EmbeddingEndpoint::resolve()['provider'];
    }

    public function embeddingHost(): ?string
    {
        return parse_url(EmbeddingEndpoint::resolve()['base_url'], PHP_URL_HOST) ?: null;
    }

    /** SEC-16 untuk endpoint embedding (dapat berbeda dari endpoint chat). */
    public function embeddingHttps(): bool
    {
        return str_starts_with(strtolower(EmbeddingEndpoint::resolve()['base_url']), 'https://');
    }

    public function embeddingsEnabled(): bool
    {
        return $this->embeddingModel() !== null;
    }

    /** Model embedding .env belum terbukti oleh ai:probe (atau probe membuktikan model lain). */
    public function embeddingUnverified(): bool
    {
        return $this->embeddingsEnabled() && ($this->probe()['capabilities']['embedding_model'] ?? null) !== $this->embeddingModel();
    }

    public function maxContextTokens(): ?int
    {
        $configured = config('ai.max_context_tokens');
        $probed = $this->probe()['capabilities']['max_context_tokens'] ?? null;

        return $configured ? (int) $configured : ($probed ? (int) $probed : null);
    }

    public function https(): bool
    {
        return str_starts_with(strtolower((string) config('ai.base_url')), 'https://');
    }

    /** Ringkasan untuk halaman Status Sistem. @return list<array{label: string, value: string, ok: bool, note: ?string}> */
    public function summary(): array
    {
        $probe = $this->probe();
        $cap = $probe['capabilities'] ?? [];

        return [
            ['label' => 'Transport', 'value' => $this->https() ? 'HTTPS' : 'HTTP', 'ok' => $this->https(),
                'note' => $this->https() ? null : 'Hanya untuk uji dengan data dummy (SEC-16). Laporan asli tidak boleh diproses (PRD 21.3).'],
            ['label' => 'Model chat', 'value' => (string) config('ai.model'), 'ok' => (bool) ($cap['chat'] ?? false), 'note' => $probe ? null : 'Jalankan php artisan ai:probe.'],
            ['label' => 'Mode JSON', 'value' => ($cap['json_mode'] ?? false) ? 'Didukung' : 'Tidak / belum diuji', 'ok' => (bool) ($cap['json_mode'] ?? false), 'note' => null],
            ['label' => 'Vision', 'value' => $this->vision() ? 'Aktif' : 'Nonaktif', 'ok' => true,
                'note' => match (true) {
                    $this->vision() => 'Gambar bukti versi sensor dikirim langsung.',
                    (bool) ($cap['vision'] ?? false) => 'Terverifikasi oleh ai:probe, tetapi AI_VISION_ENABLED=false. Bukti dikirim sebagai teks OCR.',
                    default => 'Belum terverifikasi. Bukti dikirim sebagai teks OCR.',
                }],
            ['label' => 'Embedding', 'value' => $this->embeddingModel()
                ? $this->embeddingModel().' ('.$this->embeddingProvider().', '.($this->embeddingHost() ?? '-').($this->embeddingHttps() ? '' : ', HTTP').')'
                : 'Tidak dipakai', 'ok' => ! $this->embeddingUnverified(),
                'note' => match (true) {
                    ! $this->embeddingsEnabled() => config('ai.embedding_model')
                        ? 'AI_EMBEDDING_BASE_URL atau AI_EMBEDDING_API_KEY belum diisi. Retrieval memakai FULLTEXT saja.'
                        : 'Retrieval memakai FULLTEXT saja.',
                    ! $this->embeddingHttps() => 'Endpoint embedding bukan HTTPS: hanya dokumen KB DUMMY yang di-embed (SEC-16).',
                    $this->embeddingUnverified() => 'Model belum terverifikasi oleh ai:probe.',
                    default => 'Dimensi '.($cap['embedding_dimension'] ?? config('ai.embedding_dimension') ?? '-').'.',
                }],
            ['label' => 'Batas konteks', 'value' => $this->maxContextTokens() ? number_format($this->maxContextTokens(), 0, ',', '.').' token' : 'Belum diketahui', 'ok' => $this->maxContextTokens() !== null,
                'note' => config('ai.max_context_tokens') ? 'Dari AI_MAX_CONTEXT_TOKENS.' : ($this->maxContextTokens() ? 'Dari hasil ai:probe.' : 'Pemotongan memakai perkiraan karakter.')],
        ];
    }
}
