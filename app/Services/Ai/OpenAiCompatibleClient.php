<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\PendingRequest;

/**
 * DESIGN 7.2: `POST {base_url}/chat/completions` dan `/embeddings` dengan pola OpenAI.
 * Gerbang HTTPS, retry, dan logging ada di HttpAiClient.
 */
class OpenAiCompatibleClient extends HttpAiClient implements AiChatClient, EmbeddingProvider
{
    private ?int $dimension = null;

    /** Klien chat (AI_BASE_URL, AI_API_KEY). */
    public static function fromConfig(): self
    {
        return new self((array) config('ai'));
    }

    protected function envPrefix(): string
    {
        return ($this->config['base_url'] ?? null) === config('ai.base_url') && ($this->config['model'] ?? null) === config('ai.model') ? 'AI' : 'AI_EMBEDDING';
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

        [$json, $ms, $attempts] = $this->post('chat/completions', $payload, $options, $this->modelName());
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

    /** Pola OpenAI tidak membedakan dokumen dan query; judul (bila ada) ditaruh di baris pertama teks. */
    public function embed(array $texts, string $purpose = self::DOCUMENT, array $titles = []): array
    {
        if ($texts === []) {
            return [];
        }
        $input = array_map(fn ($t, $i) => trim((($titles[$i] ?? null) ? $titles[$i]."\n" : '').$t), array_values($texts), array_keys(array_values($texts)));
        [$json] = $this->post('embeddings', ['model' => $this->embeddingModel(), 'input' => $input], [], $this->embeddingModel());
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
        $data = $this->getJson('models')['data'] ?? [];

        return array_values(array_filter(array_map(fn ($m) => is_array($m) ? ($m['id'] ?? null) : null, (array) $data)));
    }

    private function embeddingModel(): string
    {
        $model = $this->config['embedding_model'] ?? null;
        if (! $model) {
            throw new AiException('AI-CONFIG', 'AI_EMBEDDING_MODEL belum diisi.');
        }

        return (string) $model;
    }

    protected function authenticate(PendingRequest $request): PendingRequest
    {
        return $request->withToken((string) $this->config['api_key']);
    }
}
