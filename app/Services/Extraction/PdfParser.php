<?php

namespace App\Services\Extraction;

use Closure;
use DOMDocument;
use DOMElement;

/**
 * DOC-04 s.d. DOC-06, DESIGN 5.1: PDF berteks dan PDF hasil scan.
 *
 * - Teks dan posisi kata: pdftotext -bbox-layout, per batch halaman (DOC-09).
 * - Halaman dengan teks di bawah ambang: pdftoppm + Tesseract TSV (FR-EXT-04).
 * - Gambar dan posisinya: pdftohtml -xml -zoom 1 (satuan poin, sama dengan pdftotext).
 * - Heading: ukuran baris relatif terhadap ukuran teks isi, level dari peringkat ukuran.
 * - Tabel: baris visual dengan beberapa segmen yang dipisah jarak lebar; kepercayaan low/medium (DOC-06).
 */
class PdfParser
{
    /** Jarak horizontal minimal antarsegmen sel tabel (poin). */
    private const CELL_GAP = 14.0;

    /** Simbol butir daftar umum, termasuk glyph Symbol/Wingdings dari Word (U+F0B7, U+F0A7). */
    private const BULLET = '/^[\x{2022}\x{25E6}\x{25AA}\x{25CF}\x{2023}\x{2043}\x{F0B7}\x{F0A7}\x{F0D8}\x{F076}o*\-–]$/u';

    private ExtractedDocument $doc;

    public function __construct(private readonly CliRunner $cli, private readonly Ocr $ocr) {}

    /**
     * @param  Closure(string, int, int): void|null  $progress  (tahap, selesai, total)
     */
    public function parse(string $path, ImageStore $images, TempDir $tmp, ?Closure $progress = null): ExtractedDocument
    {
        $this->doc = new ExtractedDocument('pdf');
        $pages = $this->pageCount($path);
        $this->doc->pageCount = $pages;
        if ($pages > config('documents.max_pages')) {
            throw ExtractionFailed::tooLarge("{$pages} halaman", 'Dokumen melebihi batas '.config('documents.max_pages').' halaman.');
        }

        // Tahap 1: kumpulkan baris visual dan gambar per halaman.
        $pageData = [];
        $batch = max(1, (int) config('documents.pdf_batch_pages'));
        for ($from = 1; $from <= $pages; $from += $batch) {
            $to = min($pages, $from + $batch - 1);
            $lines = $this->textLines($path, $from, $to, $tmp);
            $imgs = $this->pageImages($path, $from, $to, $tmp, $images);
            for ($p = $from; $p <= $to; $p++) {
                $pageLines = $lines[$p]['lines'] ?? [];
                $chars = array_sum(array_map(fn ($l) => mb_strlen($l['text']), $pageLines));
                $ocr = false;
                if ($chars < config('documents.scan_text_threshold')) {
                    $progress && $progress('ocr', $p, $pages);
                    [$pageLines, $conf] = $this->ocrPage($path, $p, $tmp);
                    $ocr = true;
                    $this->doc->warn('DOC-05', $pageLines
                        ? 'Halaman dibaca dengan OCR (kepercayaan rata-rata '.round((float) $conf).'%). Struktur heading dan tabel pada halaman ini mungkin tidak akurat.'
                        : 'Halaman tidak berisi teks yang dapat dibaca, termasuk dengan OCR.', "halaman {$p}");
                }
                $pageData[$p] = [
                    'rows' => $this->rows($pageLines),
                    'images' => $imgs[$p] ?? [],
                    'ocr' => $ocr,
                    'height' => $lines[$p]['height'] ?? 842.0,
                    'width' => $lines[$p]['width'] ?? 595.0,
                ];
            }
            $progress && $progress('text', $to, $pages);
        }

        // Tahap 2: klasifikasi heading/paragraf/tabel dan susun blok berurutan.
        $this->dropRepeatedMargins($pageData);
        $bodyH = $this->bodyHeight($pageData);
        $levels = $this->headingLevels($pageData, $bodyH);
        foreach ($pageData as $p => $data) {
            $this->emitPage($p, $data, $bodyH, $levels);
        }

        return $this->doc;
    }

    private function pageCount(string $path): int
    {
        $out = $this->cli->run('pdfinfo', [$path], allowFailure: true);
        if ($out['exit'] !== 0) {
            $err = strtolower($out['stderr']);
            throw ExtractionFailed::unreadable(trim($out['stderr']), str_contains($err, 'password')
                ? 'Dokumen terproteksi kata sandi tidak dapat diproses.' : null);
        }
        if (! preg_match('/^Pages:\s+(\d+)/m', $out['stdout'], $m) || (int) $m[1] < 1) {
            throw ExtractionFailed::unreadable('Jumlah halaman tidak terbaca.');
        }

        return (int) $m[1];
    }

    /**
     * @return array<int, array{width: float, height: float, lines: list<array>}>
     */
    private function textLines(string $path, int $from, int $to, TempDir $tmp): array
    {
        $out = $tmp->file("text-{$from}.html");
        $this->cli->run('pdftotext', ['-bbox-layout', '-enc', 'UTF-8', '-f', (string) $from, '-l', (string) $to, $path, $out]);

        $dom = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $ok = $dom->loadXML((string) file_get_contents($out), LIBXML_NONET | LIBXML_PARSEHUGE | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        @unlink($out);
        if (! $ok) {
            throw ExtractionFailed::unreadable('Keluaran pdftotext tidak terbaca.');
        }

        $result = [];
        $p = $from;
        foreach ($dom->getElementsByTagName('page') as $page) {
            /** @var DOMElement $page */
            $lines = [];
            foreach ($page->getElementsByTagName('line') as $line) {
                /** @var DOMElement $line */
                $words = [];
                foreach ($line->getElementsByTagName('word') as $w) {
                    /** @var DOMElement $w */
                    $words[] = ['t' => $w->textContent, 'x0' => (float) $w->getAttribute('xMin'), 'x1' => (float) $w->getAttribute('xMax'),
                        'y0' => (float) $w->getAttribute('yMin'), 'y1' => (float) $w->getAttribute('yMax')];
                }
                // Satu <line> Poppler kadang memuat kata dari beberapa baris visual (mis. kolom simbol butir).
                foreach (self::splitByY($words) as $ws) {
                    $lines[] = $this->lineFromWords($ws);
                }
            }
            $result[$p] = ['width' => (float) $page->getAttribute('width'), 'height' => (float) $page->getAttribute('height'), 'lines' => $lines];
            $p++;
        }

        return $result;
    }

    /** @return list<list<array>> */
    private static function splitByY(array $words): array
    {
        usort($words, fn ($a, $b) => ($a['y0'] + $a['y1']) <=> ($b['y0'] + $b['y1']));
        $groups = [];
        foreach ($words as $w) {
            $c = ($w['y0'] + $w['y1']) / 2;
            $h = $w['y1'] - $w['y0'];
            $g = $groups ? count($groups) - 1 : null;
            if ($g !== null && abs($c - $groups[$g]['c']) <= 0.5 * max($h, $groups[$g]['h'])) {
                $groups[$g]['w'][] = $w;
            } else {
                $groups[] = ['c' => $c, 'h' => $h, 'w' => [$w]];
            }
        }

        return array_column($groups, 'w');
    }

    /** Kelompokkan kata ke segmen berdasarkan jarak horizontal. */
    private static function segmentsByGap(array $words): array
    {
        $segments = [];
        $cur = null;
        foreach ($words as $w) {
            if ($cur && $w['x0'] - $cur['x1'] <= self::CELL_GAP) {
                $cur['text'] .= ' '.$w['t'];
                $cur['x1'] = $w['x1'];
            } else {
                if ($cur) {
                    $segments[] = $cur;
                }
                $cur = ['text' => $w['t'], 'x0' => $w['x0'], 'x1' => $w['x1']];
            }
        }
        if ($cur) {
            $segments[] = $cur;
        }

        return $segments;
    }

    /**
     * Bagi kata ke kolom tabel yang sudah dikenal. Null bila awal teks di kolom lain tidak sejajar dengan tepi kolom
     * (artinya baris ini paragraf biasa, bukan sel).
     */
    private static function segmentsByColumns(array $words, array $cols): ?array
    {
        $segments = [];
        foreach ($words as $w) {
            $col = 0;
            foreach ($cols as $i => $cx) {
                if ($w['x0'] >= $cx - 3) {
                    $col = $i;
                }
            }
            if (! isset($segments[$col])) {
                if ($col > 0 && abs($w['x0'] - $cols[$col]) > 4) {
                    return null;
                }
                $segments[$col] = ['text' => $w['t'], 'x0' => $w['x0'], 'x1' => $w['x1']];
            } else {
                $segments[$col]['text'] .= ' '.$w['t'];
                $segments[$col]['x1'] = $w['x1'];
            }
        }
        ksort($segments);

        return array_values($segments);
    }

    /** @param list<array{t: string, x0: float, x1: float, y0: float, y1: float}> $words */
    private function lineFromWords(array $words, ?float $conf = null): array
    {
        usort($words, fn ($a, $b) => $a['x0'] <=> $b['x0']);
        // Simbol butir daftar di awal baris bukan sel tabel: gabungkan dengan teks setelahnya.
        if (count($words) > 1 && preg_match(self::BULLET, $words[0]['t'])) {
            $bullet = array_shift($words);
            $words[0]['t'] = '• '.$words[0]['t'];
            $words[0]['x0'] = $bullet['x0'];
        }

        return [
            'text' => implode(' ', array_column($words, 't')),
            'x0' => min(array_column($words, 'x0')), 'x1' => max(array_column($words, 'x1')),
            'y0' => min(array_column($words, 'y0')), 'y1' => max(array_column($words, 'y1')),
            'h' => Ocr::median(array_map(fn ($w) => $w['y1'] - $w['y0'], $words)),
            // Segmen dipisah jarak lebar: kandidat sel tabel.
            'segments' => self::segmentsByGap($words),
            'words' => $words,
            'conf' => $conf,
        ];
    }

    /**
     * Gabungkan baris yang sejajar secara vertikal (sel tabel yang dipisah pdftotext) menjadi satu baris visual.
     *
     * @param  list<array>  $lines
     * @return list<array>
     */
    private function rows(array $lines): array
    {
        usort($lines, fn ($a, $b) => [$a['y0'], $a['x0']] <=> [$b['y0'], $b['x0']]);
        $rows = [];
        foreach ($lines as $line) {
            $last = $rows ? count($rows) - 1 : null;
            if ($last !== null) {
                $r = $rows[$last];
                $overlap = min($r['y1'], $line['y1']) - max($r['y0'], $line['y0']);
                if ($overlap > 0.5 * min($r['h'], $line['h']) && ($line['x0'] >= $r['x1'] || $line['x1'] <= $r['x0'])) {
                    $segments = array_merge($r['segments'], $line['segments']);
                    usort($segments, fn ($a, $b) => $a['x0'] <=> $b['x0']);
                    $rows[$last] = [
                        'text' => implode(' ', array_column($segments, 'text')),
                        'x0' => min($r['x0'], $line['x0']), 'x1' => max($r['x1'], $line['x1']),
                        'y0' => min($r['y0'], $line['y0']), 'y1' => max($r['y1'], $line['y1']),
                        'h' => max($r['h'], $line['h']),
                        'segments' => $segments,
                        'words' => array_merge($r['words'], $line['words']),
                        'conf' => $r['conf'] ?? $line['conf'],
                    ];

                    continue;
                }
            }
            $rows[] = $line;
        }

        return array_map([$this, 'mergeBullet'], $rows);
    }

    /** Segmen pertama berupa simbol butir: gabungkan dengan segmen berikutnya (daftar, bukan tabel). */
    private function mergeBullet(array $row): array
    {
        $segs = $row['segments'];
        if (count($segs) > 1 && preg_match(self::BULLET, trim($segs[0]['text']))) {
            $segs[1]['text'] = '• '.$segs[1]['text'];
            $segs[1]['x0'] = $segs[0]['x0'];
            array_shift($segs);
            $row['segments'] = $segs;
            $row['text'] = implode(' ', array_column($segs, 'text'));
            $words = $row['words'];
            usort($words, fn ($a, $b) => $a['x0'] <=> $b['x0']);
            if (count($words) > 1) {
                $bullet = array_shift($words);
                $words[0]['t'] = '• '.$words[0]['t'];
                $words[0]['x0'] = $bullet['x0'];
            }
            $row['words'] = $words;
            // Glyph butir sering lebih tinggi dari teks; tinggi baris dihitung dari teksnya saja.
            $row['h'] = Ocr::median(array_map(fn ($w) => $w['y1'] - $w['y0'], $words));
        }

        return $row;
    }

    /** @return array{0: list<array>, 1: ?float} */
    private function ocrPage(string $path, int $page, TempDir $tmp): array
    {
        $dpi = (int) config('documents.ocr_dpi');
        $prefix = $tmp->file("page-{$page}");
        $this->cli->run('pdftoppm', ['-r', (string) $dpi, '-f', (string) $page, '-l', (string) $page, '-png', '-singlefile', $path, $prefix]);
        $png = $prefix.'.png';
        if (! is_file($png)) {
            throw ExtractionFailed::unreadable("Halaman {$page} tidak dapat diubah menjadi gambar.");
        }
        $result = $this->ocr->read($png);
        @unlink($png);

        // Piksel -> poin agar sama dengan koordinat pdftotext.
        $k = 72 / $dpi;
        $lines = array_map(function ($l) use ($k) {
            $words = [['t' => $l['text'], 'x0' => $l['x0'] * $k, 'x1' => $l['x1'] * $k, 'y0' => $l['y0'] * $k, 'y1' => $l['y1'] * $k]];
            $line = $this->lineFromWords($words, $l['conf']);
            $line['h'] = $l['h'] * $k;

            return $line;
        }, $result['lines']);

        return [$lines, $result['confidence']];
    }

    /**
     * @return array<int, list<array{top: float, image: array}>>
     */
    private function pageImages(string $path, int $from, int $to, TempDir $tmp, ImageStore $store): array
    {
        $prefix = $tmp->file("img-{$from}");
        $out = $this->cli->run('pdftohtml', ['-xml', '-zoom', '1', '-q', '-nodrm', '-fmt', 'png', '-f', (string) $from, '-l', (string) $to, $path, $prefix], allowFailure: true);
        $xmlFile = $prefix.'.xml';
        if ($out['exit'] !== 0 || ! is_file($xmlFile)) {
            $this->doc->warn('DOC-12', 'Gambar pada halaman ini tidak dapat diekstrak.', "halaman {$from}-{$to}");

            return [];
        }

        $dom = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $dom->loadXML((string) file_get_contents($xmlFile), LIBXML_NONET | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $result = [];
        $minPx = (int) config('documents.min_image_px');
        foreach ($dom->getElementsByTagName('page') as $page) {
            /** @var DOMElement $page */
            $p = (int) $page->getAttribute('number');
            $pageArea = max(1.0, (float) $page->getAttribute('width') * (float) $page->getAttribute('height'));
            foreach ($page->getElementsByTagName('image') as $img) {
                /** @var DOMElement $img */
                $src = $img->getAttribute('src');
                $file = is_file($src) ? $src : $tmp->file(basename($src));
                if (! is_file($file)) {
                    continue;
                }
                $w = (float) $img->getAttribute('width');
                $h = (float) $img->getAttribute('height');
                $size = @getimagesize($file) ?: [0, 0];
                // Abaikan ikon/garis kecil dan gambar satu halaman penuh (latar halaman hasil scan).
                if ($size[0] < $minPx || $size[1] < $minPx || ($w * $h) / $pageArea > 0.85) {
                    @unlink($file);

                    continue;
                }
                $stored = $store->putFile($file, 'png');
                @unlink($file);
                $result[$p][] = ['top' => (float) $img->getAttribute('top'), 'image' => $stored + ['bbox' => [
                    round((float) $img->getAttribute('left'), 1), round((float) $img->getAttribute('top'), 1), round($w, 1), round($h, 1),
                ]]];
            }
        }
        @unlink($xmlFile);
        foreach (glob($prefix.'*') ?: [] as $leftover) {
            @unlink($leftover);
        }

        return $result;
    }

    /**
     * Header/footer yang berulang di banyak halaman (teks sama di zona atas/bawah) dibuang, dengan satu peringatan.
     * Angka dinormalisasi agar nomor halaman ikut dikenali.
     */
    private function dropRepeatedMargins(array &$pageData): void
    {
        $total = count($pageData);
        if ($total < 2) {
            return;
        }
        $key = fn (array $r) => preg_replace('/\d+/', '#', mb_strtolower(trim($r['text'])));
        $inMargin = fn (array $r, array $d) => $r['y0'] < $d['height'] * 0.08 || $r['y1'] > $d['height'] * 0.92;

        $counts = [];
        foreach ($pageData as $d) {
            foreach (array_unique(array_map($key, array_filter($d['rows'], fn ($r) => $inMargin($r, $d)))) as $k) {
                $counts[$k] = ($counts[$k] ?? 0) + 1;
            }
        }
        $repeated = array_keys(array_filter($counts, fn ($c) => $c >= max(2, (int) ceil($total * 0.5))));
        if (! $repeated) {
            return;
        }
        foreach ($pageData as $p => $d) {
            $pageData[$p]['rows'] = array_values(array_filter($d['rows'], fn ($r) => ! ($inMargin($r, $d) && in_array($key($r), $repeated, true))));
        }
        $this->doc->warn('DOC-08', 'Header dan footer berulang tidak dibaca sebagai isi laporan.');
    }

    private function bodyHeight(array $pageData): float
    {
        // Tinggi baris paling umum (dibobot jumlah karakter) dianggap ukuran teks isi.
        $hist = [];
        foreach ($pageData as $data) {
            foreach ($data['rows'] as $r) {
                $k = (string) round($r['h'], 1);
                $hist[$k] = ($hist[$k] ?? 0) + mb_strlen($r['text']);
            }
        }
        if (! $hist) {
            return 12.0;
        }
        arsort($hist);

        return (float) array_key_first($hist);
    }

    /** @return array<string, int> ukuran (dibulatkan) => level heading */
    private function headingLevels(array $pageData, float $bodyH): array
    {
        $sizes = [];
        foreach ($pageData as $data) {
            foreach ($data['rows'] as $r) {
                if ($this->isHeadingCandidate($r, $bodyH)) {
                    $sizes[(string) round($r['h'])] = true;
                }
            }
        }
        $keys = array_map('floatval', array_keys($sizes));
        rsort($keys);
        $levels = [];
        foreach (array_slice($keys, 0, 6) as $i => $size) {
            $levels[(string) round($size)] = $i + 1;
        }

        return $levels;
    }

    private function isHeadingCandidate(array $row, float $bodyH): bool
    {
        $text = trim($row['text']);

        // Tinggi baris hasil OCR tidak stabil (garis miring, huruf kapital), jadi baris OCR tidak dijadikan heading.
        // Segmenter mengenali struktur dokumen scan dari pola penomoran dan label.
        if (($row['conf'] ?? null) !== null) {
            return false;
        }

        return count($row['segments']) === 1
            && $row['h'] >= $bodyH * 1.12
            && mb_strlen($text) <= 160
            && ! preg_match('/[.,;]$/u', $text);
    }

    private function emitPage(int $page, array $data, float $bodyH, array $levels): void
    {
        // Susun item berdasarkan posisi vertikal: baris teks dan gambar.
        $items = [];
        foreach ($data['rows'] as $r) {
            $items[] = ['y' => $r['y0'], 'kind' => 'row', 'row' => $r];
        }
        foreach ($data['images'] as $img) {
            $items[] = ['y' => $img['top'], 'kind' => 'image', 'image' => $img['image']];
        }
        usort($items, fn ($a, $b) => $a['y'] <=> $b['y']);

        $para = null;
        $table = null;
        $flushPara = function () use (&$para, $page, $data) {
            if ($para) {
                $confs = array_filter(array_column($para['rows'], 'conf'), fn ($c) => $c !== null);
                $this->doc->paragraph(implode("\n", array_column($para['rows'], 'text')), $page,
                    $data['ocr'] ? 'ocr' : 'text', $confs ? round(array_sum($confs) / count($confs), 1) : null, true);
                $para = null;
            }
        };
        $heading = null;
        $flushHeading = function () use (&$heading, $page) {
            if ($heading) {
                $this->doc->heading($heading['text'], $heading['level'], $page);
                $heading = null;
            }
        };
        $flushTable = function () use (&$table, $page) {
            if ($table) {
                $uniform = count(array_unique(array_map('count', $table['rows']))) === 1;
                $this->doc->table($table['rows'], $uniform && count($table['rows']) > 1 ? 'medium' : 'low', $page);
                $table = null;
            }
        };

        foreach ($items as $item) {
            if ($item['kind'] === 'image') {
                $flushHeading();
                $flushPara();
                $flushTable();
                $this->doc->image($this->doc->nextImageId(), $item['image'], $page);

                continue;
            }
            $r = $item['row'];
            $multi = count($r['segments']) >= 2;
            $isHeading = $this->isHeadingCandidate($r, $bodyH) && isset($levels[(string) round($r['h'])]);

            if ($table && ! $isHeading && ($cells = $this->tableCells($table, $r)) !== null) {
                $this->appendToTable($table, $r, $cells);

                continue;
            }
            if ($multi) {
                $flushHeading();
                $flushPara();
                $flushTable();
                $table = ['cols' => array_column($r['segments'], 'x0'), 'rows' => [array_column($r['segments'], 'text')], 'last' => $r];

                continue;
            }
            $flushTable();

            if ($isHeading) {
                $flushPara();
                $level = $levels[(string) round($r['h'])];
                // Heading panjang yang terpotong ke baris berikutnya digabung.
                if ($heading && $heading['level'] === $level && 0.6 * $r['h'] > $r['y0'] - $heading['y1']) {
                    $heading['text'] .= ' '.$r['text'];
                    $heading['y1'] = $r['y1'];
                } else {
                    $flushHeading();
                    $heading = ['text' => $r['text'], 'level' => $level, 'y1' => $r['y1']];
                }

                continue;
            }
            $flushHeading();
            // Gabungkan baris berurutan menjadi satu paragraf bila jaraknya rapat dan ukurannya sama.
            if ($para) {
                $last = end($para['rows']);
                $gap = $r['y0'] - $last['y1'];
                if ($gap < 0.6 * $bodyH && abs($r['h'] - $last['h']) < 1.0) {
                    $para['rows'][] = $r;

                    continue;
                }
                $flushPara();
            }
            $para = ['rows' => [$r]];
        }
        $flushHeading();
        $flushPara();
        $flushTable();
    }

    /**
     * Sel untuk baris lanjutan tabel: rapat dengan baris tabel sebelumnya dan teksnya sejajar kolom tabel.
     *
     * @return array<int, string>|null indeks kolom => teks
     */
    private function tableCells(array $table, array $row): ?array
    {
        $gap = $row['y0'] - $table['last']['y1'];
        if ($gap > 2.5 * $row['h'] || $row['x0'] < $table['cols'][0] - 6) {
            return null;
        }
        $words = $row['words'];
        usort($words, fn ($a, $b) => $a['x0'] <=> $b['x0']);
        $segments = self::segmentsByColumns($words, $table['cols']);
        if ($segments === null) {
            return null;
        }
        $cells = [];
        foreach ($segments as $seg) {
            $cells[$this->columnOf($table['cols'], $seg['x0'])] = $seg['text'];
        }
        // Baris baru (bukan lanjutan rapat di dalam sel) harus mengisi minimal dua kolom;
        // baris satu sel setelah tabel biasanya paragraf atau judul bagian berikutnya.
        $tight = $gap < 0.45 * $row['h'];
        if (! $tight && count($table['cols']) > 1 && count($cells) < 2) {
            return null;
        }

        return $cells;
    }

    /** @param array<int, string> $cells */
    private function appendToTable(array &$table, array $row, array $cells): void
    {
        $gap = $row['y0'] - $table['last']['y1'];
        // Jarak sangat rapat = baris teks lanjutan di dalam sel yang sama.
        $continuation = $gap < 0.45 * $row['h'];
        if (! $continuation) {
            $table['rows'][] = array_fill(0, count($table['cols']), '');
        }
        $i = count($table['rows']) - 1;
        foreach ($cells as $c => $text) {
            $table['rows'][$i][$c] = trim(($table['rows'][$i][$c] ?? '')."\n".$text);
        }
        $table['last'] = $row;
    }

    private function columnOf(array $cols, float $x): ?int
    {
        foreach ($cols as $i => $cx) {
            if (abs($x - $cx) <= 8) {
                return $i;
            }
        }
        // Teks dengan indentasi di dalam kolom: pilih kolom terdekat di sebelah kirinya.
        $best = null;
        foreach ($cols as $i => $cx) {
            if ($x >= $cx - 2) {
                $best = $i;
            }
        }

        return $best;
    }
}
