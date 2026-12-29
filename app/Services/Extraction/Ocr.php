<?php

namespace App\Services\Extraction;

/**
 * DOC-05, DOC-07, FR-EXT-04: OCR dengan Tesseract (ind+eng), keluaran TSV.
 * Menyimpan skor kepercayaan per kata dan posisi kata (dipakai sensor gambar FR-SAN-02).
 */
class Ocr
{
    public function __construct(private readonly CliRunner $cli) {}

    /**
     * @return array{
     *   text: string,
     *   confidence: ?float,
     *   words: list<array{t: string, c: float, x: int, y: int, w: int, h: int}>,
     *   lines: list<array{text: string, conf: ?float, x0: int, y0: int, x1: int, y1: int, h: float, par: string}>
     * }
     */
    public function read(string $imagePath, int $psm = 3): array
    {
        $out = $this->cli->run('tesseract', [
            $imagePath, 'stdout',
            '-l', config('documents.ocr_languages'),
            '--psm', (string) $psm,
            'tsv',
        ], config('documents.ocr_timeout'));

        return self::parseTsv($out['stdout']);
    }

    public static function parseTsv(string $tsv): array
    {
        $words = [];
        $lines = [];
        foreach (preg_split('/\R/', trim($tsv)) as $i => $row) {
            if ($i === 0 || $row === '') {
                continue; // header
            }
            $c = explode("\t", $row);
            if (count($c) < 12 || (int) $c[0] !== 5) {
                continue; // hanya level kata
            }
            $text = trim($c[11]);
            $conf = (float) $c[10];
            if ($text === '' || $conf < 0) {
                continue;
            }
            $word = ['t' => $text, 'c' => round($conf, 1), 'x' => (int) $c[6], 'y' => (int) $c[7], 'w' => (int) $c[8], 'h' => (int) $c[9]];
            $words[] = $word;

            $key = $c[2].'.'.$c[3].'.'.$c[4]; // block.par.line
            $lines[$key] ??= ['words' => [], 'par' => $c[2].'.'.$c[3]];
            $lines[$key]['words'][] = $word;
        }

        $outLines = [];
        foreach ($lines as $l) {
            $ws = $l['words'];
            $confs = array_column($ws, 'c');
            $outLines[] = [
                'text' => implode(' ', array_column($ws, 't')),
                'conf' => $confs ? round(array_sum($confs) / count($confs), 1) : null,
                'x0' => min(array_column($ws, 'x')),
                'y0' => min(array_column($ws, 'y')),
                'x1' => max(array_map(fn ($w) => $w['x'] + $w['w'], $ws)),
                'y1' => max(array_map(fn ($w) => $w['y'] + $w['h'], $ws)),
                'h' => self::median(array_column($ws, 'h')),
                'par' => $l['par'],
            ];
        }

        $confs = array_column($words, 'c');

        return [
            'text' => implode("\n", array_column($outLines, 'text')),
            'confidence' => $confs ? round(array_sum($confs) / count($confs), 2) : null,
            'words' => $words,
            'lines' => $outLines,
        ];
    }

    /** @param list<int|float> $values */
    public static function median(array $values): float
    {
        if (! $values) {
            return 0.0;
        }
        sort($values);
        $n = count($values);

        return $n % 2 ? (float) $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
    }
}
