<?php

namespace App\Services\Extraction;

/**
 * Struktur mentah dokumen (DOC-01): daftar blok berurutan tanpa interpretasi finding.
 * Blok: heading | paragraph | table | image. Semua parser (DOCX, PDF, OCR) menghasilkan bentuk yang sama,
 * sehingga segmenter tidak bergantung pada format asal.
 */
class ExtractedDocument
{
    /** @var list<array<string, mixed>> */
    public array $blocks = [];

    /** @var list<array{code: string, location: ?string, message: string}> */
    public array $warnings = [];

    public ?int $pageCount = null;

    private int $order = 0;

    private int $tableSeq = 0;

    private int $imageSeq = 0;

    public function __construct(public readonly string $sourceFormat) {}

    public function heading(string $text, int $level, ?int $page = null): void
    {
        $text = self::clean($text);
        if ($text !== '') {
            $this->blocks[] = ['type' => 'heading', 'order' => ++$this->order, 'level' => max(1, min(6, $level)), 'text' => $text, 'page' => $page];
        }
    }

    /**
     * @param  bool  $softWrap  true bila baris baru di dalam teks hanya pemotongan baris tampilan (PDF), bukan baris baru sungguhan
     */
    public function paragraph(string $text, ?int $page = null, string $source = 'text', ?float $confidence = null, bool $softWrap = false): void
    {
        $text = self::clean($text);
        if ($text !== '') {
            $this->blocks[] = array_filter(['type' => 'paragraph', 'order' => ++$this->order, 'text' => $text, 'page' => $page,
                'source' => $source, 'confidence' => $confidence, 'soft_wrap' => $softWrap ?: null], fn ($v) => $v !== null);
        }
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<array{row: int, col: int, kind: string, span?: int}>  $merged  sel gabungan (FR-EXT-02)
     * @param  array<int, list<string>>  $rowImages  id gambar per baris tabel
     */
    public function table(array $rows, string $confidence, ?int $page = null, array $merged = [], array $rowImages = []): string
    {
        $id = 't'.(++$this->tableSeq);
        $rows = array_map(fn ($r) => array_map(fn ($c) => self::clean((string) $c), $r), $rows);
        $this->blocks[] = array_filter(['type' => 'table', 'order' => ++$this->order, 'id' => $id, 'rows' => $rows, 'confidence' => $confidence,
            'page' => $page, 'merged' => $merged ?: null, 'row_images' => $rowImages ?: null], fn ($v) => $v !== null);

        return $id;
    }

    /** Mendaftarkan id gambar baru. Data gambar ditambahkan lewat image(). */
    public function nextImageId(): string
    {
        return 'img'.(++$this->imageSeq);
    }

    /** @param array<string, mixed> $image hasil ImageStore::put() */
    public function image(string $id, array $image, ?int $page = null, bool $inline = true): void
    {
        $this->blocks[] = ['type' => 'image', 'order' => ++$this->order, 'id' => $id, 'page' => $page, 'inline' => $inline] + $image;
    }

    public function warn(string $code, string $message, ?string $location = null): void
    {
        $this->warnings[] = ['code' => $code, 'location' => $location, 'message' => $message];
    }

    /** @return list<array<string, mixed>> */
    public function images(): array
    {
        return array_values(array_filter($this->blocks, fn ($b) => $b['type'] === 'image'));
    }

    public static function clean(string $text): string
    {
        $text = str_replace(["\u{00A0}", "\u{200B}", "\u{FEFF}"], [' ', '', ''], $text);
        $text = preg_replace('/[^\S\n]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */u', "\n", $text) ?? $text;

        return trim(preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text);
    }
}
