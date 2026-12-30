<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\PendingRequest;

/**
 * Embedding lewat Gemini API (Google AI Studio), endpoint native:
 * `POST {base}/models/{model}:batchEmbedContents`, autentikasi header `x-goog-api-key`.
 *
 * - Setiap teks dikirim sebagai item `requests[]` tersendiri. Gemini Embedding 2 menggabungkan beberapa input dalam
 *   satu `content` menjadi satu vektor, jadi teks tidak boleh disatukan.
 * - `task_type` tidak didukung gemini-embedding-2; instruksi tugas ditulis sebagai awalan teks sesuai dokumentasi:
 *   query `task: search result | query: ...`, dokumen `title: ... | text: ...`.
 * - `output_dimensionality` diisi dari AI_EMBEDDING_DIMENSION bila ada (default model 3072).
 */
class GeminiEmbeddingClient extends HttpAiClient implements EmbeddingProvider
{
    public const DEFAULT_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    private ?int $dimension = null;

    public function embed(array $texts, string $purpose = self::DOCUMENT, array $titles = []): array
    {
        if ($texts === []) {
            return [];
        }
        $model = $this->model();
        $dimension = (int) ($this->config['embedding_dimension'] ?? 0);
        $requests = [];
        foreach (array_values($texts) as $i => $text) {
            $requests[] = array_filter([
                'model' => 'models/'.$model,
                'content' => ['parts' => [['text' => self::instruct((string) $text, $purpose, $titles[$i] ?? null)]]],
                'output_dimensionality' => $dimension > 0 ? $dimension : null,
            ], fn ($v) => $v !== null);
        }

        [$json] = $this->post("models/{$model}:batchEmbedContents", ['requests' => $requests], [], $model);
        $rows = $json['embeddings'] ?? null;
        if (! is_array($rows) || count($rows) !== count($texts)) {
            throw new AiException('AI-REJECTED', 'Respons embedding tidak sesuai jumlah input.');
        }
        $vectors = [];
        foreach ($rows as $row) {
            $values = is_array($row) ? ($row['values'] ?? null) : null;
            if (! is_array($values) || $values === []) {
                throw new AiException('AI-REJECTED', 'Respons embedding tidak memuat vektor.');
            }
            $vectors[] = array_map('floatval', $values);
        }
        $this->dimension = count($vectors[0]);

        return $vectors;
    }

    /** Format teks retrieval asimetris yang direkomendasikan untuk gemini-embedding-2. */
    public static function instruct(string $text, string $purpose, ?string $title = null): string
    {
        if ($purpose === self::QUERY) {
            return 'task: search result | query: '.$text;
        }
        $title = trim(preg_replace('/\s+/u', ' ', (string) $title) ?? '');

        return 'title: '.($title !== '' ? $title : 'none').' | text: '.$text;
    }

    /** GET /models: nama model yang dapat dipakai key ini (untuk ai:probe). @return list<string> */
    public function listModels(): array
    {
        return array_values(array_filter(array_map(
            fn ($m) => is_array($m) && isset($m['name']) ? preg_replace('~^models/~', '', (string) $m['name']) : null,
            (array) ($this->getJson('models?pageSize=1000')['models'] ?? []),
        )));
    }

    public function modelName(): string
    {
        return (string) ($this->config['embedding_model'] ?? '');
    }

    public function dimension(): int
    {
        return $this->dimension ?? (int) ($this->config['embedding_dimension'] ?? 0);
    }

    protected function authenticate(PendingRequest $request): PendingRequest
    {
        return $request->withHeaders(['x-goog-api-key' => (string) $this->config['api_key']]);
    }

    protected function envPrefix(): string
    {
        return 'AI_EMBEDDING';
    }

    private function model(): string
    {
        $model = preg_replace('~^models/~', '', (string) ($this->config['embedding_model'] ?? ''));
        if ($model === '' || ! preg_match('~^[A-Za-z0-9._-]+$~', $model)) {
            throw new AiException('AI-CONFIG', 'AI_EMBEDDING_MODEL belum diisi atau tidak valid.');
        }

        return $model;
    }
}
