<?php

namespace App\Services\Kb;

/**
 * RAG-01/RAG-02: normalisasi lalu pemecahan per heading.
 * Bagian yang lebih panjang dari ukuran chunk dipecah dengan ukuran tetap dan overlap, di batas spasi terdekat.
 * Setiap chunk menyimpan jalur heading dan halaman pertama bagian tersebut (bila ada).
 */
class KbChunker
{
    private const PATH_SEPARATOR = ' > ';

    public function __construct(
        private readonly int $size = 1500,
        private readonly int $overlap = 150,
    ) {}

    public static function fromConfig(): self
    {
        return new self((int) config('ai.rag.chunk_size'), (int) config('ai.rag.chunk_overlap'));
    }

    /**
     * @param  list<array<string, mixed>>  $blocks  blok ExtractedDocument
     * @return list<array{ordinal: int, heading_path: ?string, page: ?int, body: string, char_count: int, metadata: array<string, mixed>}>
     */
    public function chunk(array $blocks): array
    {
        $sections = [];
        $stack = [];
        $current = ['path' => null, 'page' => null, 'parts' => []];
        $close = function () use (&$current, &$sections) {
            if ($current['parts']) {
                $sections[] = $current;
            }
        };

        foreach ($blocks as $b) {
            if ($b['type'] === 'heading') {
                $close();
                $level = (int) $b['level'];
                $stack = array_filter($stack, fn ($l) => $l < $level, ARRAY_FILTER_USE_KEY);
                $stack[$level] = $b['text'];
                ksort($stack);
                $current = ['path' => implode(self::PATH_SEPARATOR, $stack), 'page' => $b['page'] ?? null, 'parts' => []];

                continue;
            }
            $text = match ($b['type']) {
                'paragraph' => self::paragraph($b),
                'table' => self::table($b['rows'] ?? []),
                default => '',
            };
            if ($text !== '') {
                $current['parts'][] = $text;
                $current['page'] ??= $b['page'] ?? null;
            }
        }
        $close();

        $chunks = [];
        foreach ($sections as $s) {
            $pieces = $this->split(self::normalize(implode("\n\n", $s['parts'])));
            foreach ($pieces as $i => $body) {
                $chunks[] = [
                    'ordinal' => count($chunks) + 1,
                    'heading_path' => $s['path'] !== null ? mb_substr($s['path'], 0, 1000) : null,
                    'page' => $s['page'],
                    'body' => $body,
                    'char_count' => mb_strlen($body),
                    'metadata' => count($pieces) > 1 ? ['part' => $i + 1, 'parts' => count($pieces)] : [],
                ];
            }
        }

        return $chunks;
    }

    /** @return list<string> */
    public function split(string $text): array
    {
        $len = mb_strlen($text);
        if ($len <= $this->size) {
            return $text === '' ? [] : [$text];
        }
        $pieces = [];
        $start = 0;
        while ($start < $len) {
            $end = min($len, $start + $this->size);
            if ($end < $len) {
                // Potong di spasi atau baris baru terakhir, asalkan potongan tidak terlalu pendek.
                $window = mb_substr($text, $start, $end - $start);
                $cut = max((int) mb_strrpos($window, "\n"), (int) mb_strrpos($window, ' '));
                if ($cut > $this->size * 0.6) {
                    $end = $start + $cut;
                }
            }
            $pieces[] = trim(mb_substr($text, $start, $end - $start));
            if ($end >= $len) {
                break;
            }
            $next = max($start + 1, $end - $this->overlap);
            // Mulai overlap di awal kata agar kata pertama chunk berikutnya tidak terpotong.
            $space = mb_strpos($text, ' ', $next);
            $start = ($space !== false && $space < $end) ? $space + 1 : $next;
        }

        return array_values(array_filter($pieces, fn ($p) => $p !== ''));
    }

    /** RAG-01: spasi seragam, butir daftar seragam, baris kosong berlebih dibuang. */
    public static function normalize(string $text): string
    {
        $text = preg_replace('/^[ \t]*[\x{2022}\x{25E6}\x{25AA}\x{25CF}\x{F0B7}\x{F0A7}*•–][ \t]+/mu', '- ', $text) ?? $text;
        $text = preg_replace('/[^\S\n]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */u', "\n", $text) ?? $text;

        return trim(preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text);
    }

    /** @param array<string, mixed> $b */
    private static function paragraph(array $b): string
    {
        $text = (string) $b['text'];

        // Baris baru PDF yang hanya pemotongan tampilan digabung kembali.
        return ! empty($b['soft_wrap']) ? str_replace("\n", ' ', $text) : $text;
    }

    /** @param list<list<string>> $rows */
    private static function table(array $rows): string
    {
        $lines = [];
        foreach ($rows as $row) {
            $cells = array_values(array_filter(array_map('trim', $row), fn ($c) => $c !== ''));
            if ($cells) {
                $lines[] = implode(' | ', $cells);
            }
        }

        return implode("\n", $lines);
    }
}
