<?php

namespace App\Services\Kb;

use App\Services\Extraction\DocxParser;
use App\Services\Extraction\ExtractedDocument;
use App\Services\Extraction\ExtractionFailed;
use App\Services\Extraction\ImageStore;
use App\Services\Extraction\PdfParser;
use App\Services\Extraction\TempDir;
use Illuminate\Support\Str;

/**
 * RAG-01: dokumen KB diekstrak dengan parser yang sama dengan laporan (Bagian 14).
 * KB hanya memakai teks, heading, dan tabel. Gambar yang ikut terbaca parser langsung dibuang.
 * TXT: baris berawalan "#" (gaya Markdown) dibaca sebagai heading, paragraf dipisah baris kosong.
 */
class KbTextExtractor
{
    public function extract(string $path, string $kind): ExtractedDocument
    {
        if ($kind === 'txt') {
            return $this->text((string) file_get_contents($path));
        }

        $images = new ImageStore('kb-tmp-'.Str::uuid());
        $tmp = new TempDir;
        try {
            // Parser menyimpan state per dokumen, jadi selalu dibuat instance baru.
            $doc = $kind === 'pdf'
                ? app(PdfParser::class)->parse($path, $images, $tmp)
                : app(DocxParser::class)->parse($path, $images, $kind);
        } finally {
            $images->discard();
            $tmp->cleanup();
        }
        if ($doc->pageCount !== null && $doc->pageCount > config('documents.max_pages')) {
            throw ExtractionFailed::tooLarge("{$doc->pageCount} halaman", 'Dokumen melebihi batas '.config('documents.max_pages').' halaman.');
        }

        return $doc;
    }

    public function text(string $content): ExtractedDocument
    {
        $doc = new ExtractedDocument('txt');
        $content = str_replace(["\r\n", "\r"], "\n", preg_replace('/^\x{FEFF}/u', '', $content) ?? $content);
        $para = [];
        $flush = function () use (&$para, $doc) {
            if ($para) {
                $doc->paragraph(implode("\n", $para));
                $para = [];
            }
        };
        foreach (explode("\n", $content) as $line) {
            if (preg_match('/^(#{1,6})\s+(.+)$/u', trim($line), $m)) {
                $flush();
                $doc->heading(rtrim($m[2], " #\t"), strlen($m[1]));
            } elseif (trim($line) === '') {
                $flush();
            } else {
                $para[] = $line;
            }
        }
        $flush();

        return $doc;
    }
}
