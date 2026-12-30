<?php

namespace App\Services\Ai;

/**
 * Endpoint embedding efektif, dihitung saat dipakai dari config `ai`.
 *
 * - Provider `openai` tanpa AI_EMBEDDING_BASE_URL: memakai endpoint dan key chat (perilaku lama).
 * - Provider `gemini` tanpa base URL: endpoint Gemini API (Google AI Studio).
 * - Bila endpoint embedding berbeda dari endpoint chat, key chat TIDAK dipakai: key tidak boleh terkirim ke host lain.
 */
final class EmbeddingEndpoint
{
    /** @return array{provider: string, base_url: string, api_key: ?string, shares_chat: bool} */
    public static function resolve(): array
    {
        $provider = strtolower((string) config('ai.embedding_provider', 'openai')) === 'gemini' ? 'gemini' : 'openai';
        $base = rtrim((string) config('ai.embedding_base_url', ''), '/');
        $chatBase = rtrim((string) config('ai.base_url', ''), '/');
        $shares = $provider === 'openai' && ($base === '' || $base === $chatBase);
        if ($shares) {
            $base = $chatBase;
        } elseif ($base === '' && $provider === 'gemini') {
            $base = GeminiEmbeddingClient::DEFAULT_BASE_URL;
        }
        $key = config('ai.embedding_api_key') ?: ($shares ? config('ai.api_key') : null);

        return ['provider' => $provider, 'base_url' => $base, 'api_key' => $key ? (string) $key : null, 'shares_chat' => $shares];
    }

    /** Config untuk klien embedding. @return array<string, mixed> */
    public static function clientConfig(array $overrides = []): array
    {
        $e = self::resolve();

        return array_merge((array) config('ai'), [
            'base_url' => $e['base_url'], 'api_key' => $e['api_key'],
            // `model` diisi model embedding agar modelName() (EmbeddingProvider) tidak mengembalikan model chat.
            'model' => (string) config('ai.embedding_model'),
        ], $overrides);
    }

    public static function make(array $overrides = []): EmbeddingProvider
    {
        $config = self::clientConfig($overrides);

        return self::resolve()['provider'] === 'gemini' ? new GeminiEmbeddingClient($config) : new OpenAiCompatibleClient($config);
    }
}
