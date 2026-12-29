<?php

namespace App\Services\Sanitization;

use App\Models\FindingImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * DESIGN 16.4 langkah 3, FR-SAN-02, SEC-09: area kata OCR yang berisi data sensitif ditutup kotak hitam.
 * Versi asli tidak diubah; versi sensor disimpan terpisah sebagai PNG baru (metadata gambar ikut terbuang).
 *
 * Status: redacted (ada area ditutup), clean (tidak ada pola sensitif), skipped (tidak dapat diperiksa:
 * format tidak didukung, OCR kosong atau keyakinan rendah). Gambar skipped tidak dikirim ke AI dan finding-nya
 * ditandai perlu review manusia (keputusan pengguna 2026-12-29, AIV-12).
 */
class ImageRedactor
{
    /** Format yang dapat dibaca GD dan OCR. */
    private const GD_MIME = ['image/png', 'image/jpeg', 'image/gif', 'image/bmp', 'image/x-ms-bmp', 'image/webp'];

    public function __construct(private readonly SensitiveDetector $detector) {}

    /** @return array{status: string, boxes: int, sanitized_key: ?string, reason: ?string} */
    public function redact(FindingImage $image): array
    {
        $disk = Storage::disk(config('documents.disk'));
        if (! in_array($image->mime, self::GD_MIME, true)) {
            return $this->skipped('format gambar tidak didukung');
        }
        $words = array_values(array_filter((array) $image->ocr_words, fn ($w) => isset($w['t'], $w['x'], $w['y'], $w['w'], $w['h']) && trim((string) $w['t']) !== ''));
        if (! $words || trim((string) $image->ocr_text) === '') {
            return $this->skipped('teks OCR tidak terbaca');
        }
        if ($image->ocr_confidence !== null && (float) $image->ocr_confidence < (float) config('sanitization.min_ocr_confidence')) {
            return $this->skipped('keyakinan OCR rendah');
        }
        if (! $image->storage_key || ! $disk->exists($image->storage_key)) {
            throw new SanitizationFailed('File gambar asli tidak ditemukan.');
        }
        $gd = @imagecreatefromstring((string) $disk->get($image->storage_key));
        if (! $gd) {
            return $this->skipped('gambar tidak dapat dibuka');
        }

        try {
            $boxes = $this->boxes($words);
            if (! imageistruecolor($gd)) {
                imagepalettetotruecolor($gd);
            }
            $black = imagecolorallocate($gd, 0, 0, 0);
            $pad = (int) config('sanitization.box_padding', 3);
            $w = imagesx($gd);
            $h = imagesy($gd);
            foreach ($boxes as [$x0, $y0, $x1, $y1]) {
                imagefilledrectangle($gd, max(0, $x0 - $pad), max(0, $y0 - $pad), min($w - 1, $x1 + $pad), min($h - 1, $y1 + $pad), $black);
            }
            ob_start();
            imagepng($gd, null, 6);
            $png = (string) ob_get_clean();
        } finally {
            imagedestroy($gd);
        }

        $key = "images/{$image->revision_id}/san-".Str::uuid().'.png';
        $disk->put($key, $png);

        return ['status' => $boxes ? 'redacted' : 'clean', 'boxes' => count($boxes), 'sanitized_key' => $key, 'reason' => null];
    }

    /**
     * Susun kata OCR menjadi baris, jalankan detektor pada teks baris, lalu ambil kotak kata yang terkena.
     *
     * @param  list<array{t: string, x: int, y: int, w: int, h: int}>  $words
     * @return list<array{int, int, int, int}>
     */
    public function boxes(array $words): array
    {
        usort($words, fn ($a, $b) => [$a['y'] + $a['h'] / 2, $a['x']] <=> [$b['y'] + $b['h'] / 2, $b['x']]);
        $lines = [];
        foreach ($words as $word) {
            $mid = $word['y'] + $word['h'] / 2;
            $placed = false;
            foreach ($lines as &$line) {
                if (abs($mid - $line['mid']) <= max($word['h'], $line['h']) * 0.5) {
                    $line['words'][] = $word;
                    $placed = true;
                    break;
                }
            }
            unset($line);
            if (! $placed) {
                $lines[] = ['mid' => $mid, 'h' => $word['h'], 'words' => [$word]];
            }
        }

        $boxes = [];
        foreach ($lines as $line) {
            usort($line['words'], fn ($a, $b) => $a['x'] <=> $b['x']);
            $text = '';
            $spans = [];
            foreach ($line['words'] as $word) {
                if ($text !== '') {
                    $text .= ' ';
                }
                $spans[] = [strlen($text), strlen($text) + strlen((string) $word['t']), $word];
                $text .= $word['t'];
            }
            foreach ($this->detector->find($text, true) as $hit) {
                $end = $hit['start'] + $hit['length'];
                foreach ($spans as [$s, $e, $word]) {
                    if ($s < $end && $hit['start'] < $e) {
                        $boxes[] = $this->partialBox($word, $s, $e, $hit['start'], $end);
                    }
                }
            }
        }

        return array_values(array_unique($boxes, SORT_REGULAR));
    }

    /**
     * Bila hanya sebagian kata yang sensitif (mis. "password=bebas"), tutup bagian itu saja berdasarkan perkiraan
     * lebar per karakter, dengan sedikit kelebihan agar tidak ada huruf yang tersisa.
     *
     * @return array{int, int, int, int}
     */
    private function partialBox(array $word, int $s, int $e, int $hitStart, int $hitEnd): array
    {
        $len = max(1, $e - $s);
        $from = max(0, $hitStart - $s);
        $to = min($len, $hitEnd - $s);
        $charW = $word['w'] / $len;
        $x0 = (int) floor($word['x'] + max(0, $from - 1) * $charW);
        $x1 = (int) ceil($word['x'] + min($len, $to + 1) * $charW);
        if ($from === 0 && $to === $len) {
            [$x0, $x1] = [$word['x'], $word['x'] + $word['w']];
        }

        return [$x0, $word['y'], $x1, $word['y'] + $word['h']];
    }

    /** @return array{status: string, boxes: int, sanitized_key: null, reason: string} */
    private function skipped(string $reason): array
    {
        return ['status' => 'skipped', 'boxes' => 0, 'sanitized_key' => null, 'reason' => $reason];
    }
}
