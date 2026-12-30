<?php

namespace App\Services\Ai;

/**
 * DESIGN 7.2: penyedia embedding untuk RAG. Bila tidak tersedia, retrieval memakai FULLTEXT saja (keputusan pengguna).
 * Penyedia dapat berbeda dari endpoint chat (AI_EMBEDDING_PROVIDER, AI_EMBEDDING_BASE_URL).
 */
interface EmbeddingProvider
{
    public const DOCUMENT = 'document';

    public const QUERY = 'query';

    /**
     * Satu vektor per teks, urutan sama dengan masukan.
     *
     * @param  list<string>  $texts
     * @param  string  $purpose  DOCUMENT (chunk KB) atau QUERY (pencarian); dipakai penyedia retrieval asimetris
     * @param  list<?string>  $titles  judul per teks (opsional), mis. judul dokumen dan jalur heading
     * @return list<list<float>>
     */
    public function embed(array $texts, string $purpose = self::DOCUMENT, array $titles = []): array;

    public function modelName(): string;

    public function dimension(): int;
}
