<?php

namespace App\Services\Kb;

/**
 * Hasil retrieval satu finding. `refs` sudah diberi ID KB-REF-n berurutan (RAG-06).
 */
class KbRetrieval
{
    /**
     * @param  string  $mode  hybrid | fulltext
     * @param  list<array<string, mixed>>  $refs
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly string $mode,
        public readonly array $refs,
        public readonly array $warnings = [],
    ) {}

    /** ERR-08: tidak ada referensi relevan. */
    public function found(): bool
    {
        return $this->refs !== [];
    }

    /** @return list<string> */
    public function refIds(): array
    {
        return array_column($this->refs, 'ref');
    }

    /**
     * DESIGN 6.5: setiap chunk dalam blok terpisah berlabel KB-REF-n, judul dokumen, versi, dan jalur heading.
     * Pembatas di dalam isi chunk dinetralkan agar isi KB tidak dapat menutup blok lebih awal (SEC-10).
     */
    public function context(): string
    {
        return implode("\n\n", array_map(function (array $r) {
            $label = "{$r['ref']} | Dokumen: {$r['document_title']} (versi {$r['version_no']})"
                .($r['heading_path'] ? " | Bagian: {$r['heading_path']}" : '')
                .($r['page'] ? " | Halaman: {$r['page']}" : '');

            return '<<<'.self::neutralize($label).">>>\n".self::neutralize($r['body'])."\n<<<AKHIR {$r['ref']}>>>";
        }, $this->refs));
    }

    /**
     * Ringkasan untuk disimpan pada hasil validasi (FR-VAL-02: referensi yang dikirim sebagai konteks).
     *
     * @return list<array<string, mixed>>
     */
    public function summary(): array
    {
        return array_map(fn ($r) => array_intersect_key($r, array_flip([
            'ref', 'chunk_id', 'kb_version_id', 'document_id', 'document_title', 'version_no', 'category', 'is_dummy',
            'heading_path', 'page', 'score', 'fulltext_rank', 'vector_rank', 'cosine',
        ])), $this->refs);
    }

    private static function neutralize(string $text): string
    {
        return str_replace(['<<<', '>>>'], ['‹‹‹', '›››'], $text);
    }
}
