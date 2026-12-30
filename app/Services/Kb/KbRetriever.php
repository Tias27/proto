<?php

namespace App\Services\Kb;

use App\Models\KbChunkEmbedding;
use App\Models\KbVersion;
use App\Services\Ai\AiCapabilities;
use App\Services\Ai\AiException;
use App\Services\Ai\EmbeddingProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RAG-05, DESIGN 6.2: retrieval referensi standar per finding.
 *
 * - FULLTEXT InnoDB (natural language mode) mengambil kandidat.
 * - Bila embedding tersedia: kosinus dihitung di PHP terhadap kandidat, atau seluruh chunk ber-embedding bila jumlahnya
 *   kecil; hasil digabung dengan reciprocal rank fusion. Hanya vektor dengan model yang sama yang dibandingkan (RAG-03).
 * - Hanya chunk dari himpunan versi KB yang diberikan (diambil saat run dimulai, FR-KB-04).
 * - Tanpa hasil relevan: penanda referensi tidak ditemukan (ERR-08), tidak menghentikan proses.
 */
class KbRetriever
{
    public function __construct(
        private readonly AiCapabilities $capabilities,
        private readonly EmbeddingProvider $embeddings,
    ) {}

    /**
     * Versi aktif dari dokumen aktif. Disimpan pada run validasi sebagai kb_version_set.
     *
     * @return list<array{document_id: int, version_id: int, version_no: int, title: string, category: string, is_dummy: bool}>
     */
    public function activeVersionSet(): array
    {
        return KbVersion::query()
            ->join('kb_documents', 'kb_documents.id', '=', 'kb_versions.kb_document_id')
            ->where('kb_versions.status', 'active')->where('kb_documents.is_active', true)
            ->orderBy('kb_documents.id')
            ->get(['kb_documents.id as document_id', 'kb_versions.id as version_id', 'kb_versions.version_no',
                'kb_documents.title', 'kb_documents.category', 'kb_documents.is_dummy'])
            ->map(fn ($v) => [
                'document_id' => (int) $v->document_id, 'version_id' => (int) $v->version_id, 'version_no' => (int) $v->version_no,
                'title' => $v->title, 'category' => $v->category, 'is_dummy' => (bool) $v->is_dummy,
            ])->all();
    }

    /**
     * ERR-07: validasi tidak boleh berjalan tanpa versi KB aktif.
     *
     * @return list<array<string, mixed>>
     *
     * @throws KbNotActive
     */
    public function requireActiveVersionSet(): array
    {
        return $this->activeVersionSet() ?: throw new KbNotActive;
    }

    /** DESIGN 6.2: query dari judul, kategori/standar, severity, dan ringkasan deskripsi finding (yang sudah disensor). */
    public static function queryForFinding(array $finding): string
    {
        $parts = [
            $finding['title'] ?? null,
            $finding['standards'] ?? null,
            $finding['severity'] ?? null,
            mb_substr((string) ($finding['description'] ?? ''), 0, 600),
        ];

        return trim(implode("\n", array_filter(array_map(fn ($p) => trim((string) $p), $parts))));
    }

    /** @param list<int> $versionIds */
    public function retrieve(string $query, array $versionIds, ?int $topK = null): KbRetrieval
    {
        $topK ??= (int) config('ai.rag.top_k');
        $terms = self::fulltextTerms($query, (array) config('ai.rag.fulltext_stopwords', []));
        if (! $versionIds || $terms === '') {
            return new KbRetrieval('fulltext', []);
        }

        $warnings = [];
        $fulltext = $this->fulltext($terms, $versionIds);
        $vector = [];
        $mode = 'fulltext';
        $model = $this->capabilities->embeddingModel();
        if ($model !== null && $this->hasEmbeddings($versionIds, $model)) {
            try {
                $vector = $this->vector($query, $versionIds, $model, array_keys($fulltext));
                $mode = 'hybrid';
            } catch (AiException $e) {
                Log::warning('Embedding query KB gagal, retrieval memakai FULLTEXT.', ['code' => $e->errorCode]);
                $warnings[] = 'Embedding query tidak tersedia; referensi diambil dengan pencarian kata kunci saja.';
            }
        }

        $ids = $this->fuse(array_keys($fulltext), array_keys($vector), $topK);

        return new KbRetrieval($mode, $this->refs($ids, $fulltext, $vector), $warnings);
    }

    /**
     * Kandidat FULLTEXT: chunk_id => skor, terurut.
     *
     * @param  list<int>  $versionIds
     * @return array<int, float>
     */
    private function fulltext(string $terms, array $versionIds): array
    {
        return DB::table('kb_chunks')
            ->selectRaw('id, MATCH(heading_path, body) AGAINST (? IN NATURAL LANGUAGE MODE) AS score', [$terms])
            ->whereIn('kb_version_id', $versionIds)
            ->whereRaw('MATCH(heading_path, body) AGAINST (? IN NATURAL LANGUAGE MODE) > 0', [$terms])
            ->orderByDesc('score')->orderBy('id')
            ->limit((int) config('ai.rag.fulltext_candidates'))
            ->pluck('score', 'id')->map(fn ($s) => (float) $s)->all();
    }

    /** @param list<int> $versionIds */
    private function hasEmbeddings(array $versionIds, string $model): bool
    {
        return KbChunkEmbedding::query()->join('kb_chunks', 'kb_chunks.id', '=', 'kb_chunk_embeddings.kb_chunk_id')
            ->whereIn('kb_chunks.kb_version_id', $versionIds)->where('kb_chunk_embeddings.model', $model)->exists();
    }

    /**
     * Kosinus terhadap kandidat FULLTEXT, atau seluruh chunk ber-embedding bila jumlahnya di bawah full_scan_limit.
     *
     * @param  list<int>  $versionIds
     * @param  list<int>  $candidateIds
     * @return array<int, float> chunk_id => kosinus, terurut
     *
     * @throws AiException
     */
    private function vector(string $query, array $versionIds, string $model, array $candidateIds): array
    {
        $q = $this->embeddings->embed([$query], EmbeddingProvider::QUERY)[0] ?? throw new AiException('ERR-05', 'Embedding query kosong.');
        $base = KbChunkEmbedding::query()->join('kb_chunks', 'kb_chunks.id', '=', 'kb_chunk_embeddings.kb_chunk_id')
            ->whereIn('kb_chunks.kb_version_id', $versionIds)
            ->where('kb_chunk_embeddings.model', $model)->where('kb_chunk_embeddings.dimension', count($q));
        if ((clone $base)->count() > (int) config('ai.rag.full_scan_limit')) {
            $base->whereIn('kb_chunk_embeddings.kb_chunk_id', $candidateIds ?: [0]);
        }

        $all = [];
        $base->select(['kb_chunk_embeddings.id', 'kb_chunk_embeddings.kb_chunk_id', 'kb_chunk_embeddings.vector'])
            ->chunkById(500, function ($rows) use ($q, &$all) {
                foreach ($rows as $row) {
                    $all[(int) $row->kb_chunk_id] = self::cosine($q, KbChunkEmbedding::unpack($row->vector));
                }
            }, 'kb_chunk_embeddings.id', 'id');

        $scores = self::relevantByCosine($all, $candidateIds, (float) config('ai.rag.min_cosine'), (float) config('ai.rag.min_cosine_margin'));
        arsort($scores);

        return array_slice($scores, 0, (int) config('ai.rag.fulltext_candidates'), true);
    }

    /**
     * ERR-08 untuk jalur vektor. Model embedding modern memberi kosinus tinggi bahkan untuk teks yang tidak berhubungan
     * (gemini-embedding-2: sekitar 0,5-0,63 untuk query acak), sehingga ambang absolut saja tidak cukup.
     * - Chunk yang juga cocok FULLTEXT: cukup lolos ambang absolut `min_cosine`.
     * - Chunk yang hanya ditemukan vektor: kosinusnya juga harus melebihi rata-rata kosinus seluruh chunk yang dihitung
     *   sebesar `min_cosine_margin`. Nilai awal dikalibrasi pada KB dummy; dikalibrasi ulang dengan RAG-08.
     *
     * @param  array<int, float>  $all  chunk_id => kosinus
     * @param  list<int>  $fulltextIds
     * @return array<int, float>
     */
    public static function relevantByCosine(array $all, array $fulltextIds, float $min, float $margin): array
    {
        if ($all === []) {
            return [];
        }
        $floor = count($all) >= 2 ? max($min, array_sum($all) / count($all) + $margin) : $min;
        $fulltext = array_flip($fulltextIds);

        return array_filter($all, fn ($cos, $id) => $cos >= $floor || (isset($fulltext[$id]) && $cos >= $min), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Reciprocal rank fusion: skor = jumlah 1 / (k + peringkat) dari tiap daftar.
     *
     * @param  list<int>  $a
     * @param  list<int>  $b
     * @return array<int, float> chunk_id => skor RRF, terurut, maksimal $topK
     */
    public static function fuseRanks(array $a, array $b, int $topK, int $k = 60): array
    {
        $scores = [];
        foreach ([$a, $b] as $list) {
            foreach (array_values($list) as $rank => $id) {
                $scores[$id] = ($scores[$id] ?? 0) + 1 / ($k + $rank + 1);
            }
        }
        // Urutan stabil: skor tertinggi, lalu ID terkecil.
        uksort($scores, fn ($x, $y) => [$scores[$y], $x] <=> [$scores[$x], $y]);

        return array_slice($scores, 0, $topK, true);
    }

    /** @return array<int, float> */
    private function fuse(array $fulltextIds, array $vectorIds, int $topK): array
    {
        return self::fuseRanks($fulltextIds, $vectorIds, $topK, (int) config('ai.rag.rrf_k'));
    }

    /**
     * @param  array<int, float>  $fused
     * @param  array<int, float>  $fulltext
     * @param  array<int, float>  $vector
     * @return list<array<string, mixed>>
     */
    private function refs(array $fused, array $fulltext, array $vector): array
    {
        if (! $fused) {
            return [];
        }
        $rows = DB::table('kb_chunks')
            ->join('kb_versions', 'kb_versions.id', '=', 'kb_chunks.kb_version_id')
            ->join('kb_documents', 'kb_documents.id', '=', 'kb_versions.kb_document_id')
            ->whereIn('kb_chunks.id', array_keys($fused))
            ->get(['kb_chunks.id', 'kb_chunks.kb_version_id', 'kb_chunks.heading_path', 'kb_chunks.page', 'kb_chunks.body',
                'kb_versions.version_no', 'kb_documents.id as document_id', 'kb_documents.title', 'kb_documents.category', 'kb_documents.is_dummy'])
            ->keyBy('id');

        $ftRank = array_flip(array_keys($fulltext));
        $vecRank = array_flip(array_keys($vector));
        $refs = [];
        foreach ($fused as $id => $score) {
            $r = $rows[$id] ?? null;
            if (! $r) {
                continue;
            }
            $refs[] = [
                'ref' => 'KB-REF-'.(count($refs) + 1),
                'chunk_id' => (int) $id,
                'kb_version_id' => (int) $r->kb_version_id,
                'document_id' => (int) $r->document_id,
                'document_title' => $r->title,
                'version_no' => (int) $r->version_no,
                'category' => $r->category,
                'is_dummy' => (bool) $r->is_dummy,
                'heading_path' => $r->heading_path,
                'page' => $r->page !== null ? (int) $r->page : null,
                'body' => $r->body,
                'score' => round($score, 6),
                'fulltext_rank' => isset($ftRank[$id]) ? $ftRank[$id] + 1 : null,
                'vector_rank' => isset($vecRank[$id]) ? $vecRank[$id] + 1 : null,
                'cosine' => isset($vector[$id]) ? round($vector[$id], 4) : null,
            ];
        }

        return $refs;
    }

    /**
     * Teks pencarian FULLTEXT: token sensor ([[DOMAIN_01]]) dan tanda baca dibuang, panjang dibatasi.
     */
    /** @param list<string> $stopwords */
    public static function fulltextTerms(string $query, array $stopwords = []): string
    {
        $q = preg_replace('/\[\[[A-Z]+_\d+\]\]/', ' ', $query) ?? '';
        $q = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $q) ?? '';
        $stop = array_flip($stopwords);
        $words = array_filter(preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY), fn ($w) => ! isset($stop[mb_strtolower($w)]));

        return trim(mb_substr(implode(' ', $words), 0, 1000));
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function cosine(array $a, array $b): float
    {
        $dot = $na = $nb = 0.0;
        $n = min(count($a), count($b));
        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] * $a[$i];
            $nb += $b[$i] * $b[$i];
        }

        return ($na > 0 && $nb > 0) ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
    }
}
