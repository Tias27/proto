<?php

namespace App\Services\Ai;

/** DESIGN 7.2: penyedia embedding untuk RAG. Bila tidak tersedia, retrieval memakai FULLTEXT saja (keputusan pengguna). */
interface EmbeddingProvider
{
    /**
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public function embed(array $texts): array;

    public function modelName(): string;

    public function dimension(): int;
}
