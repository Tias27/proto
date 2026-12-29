<?php

namespace App\Services\Documents;

use ZipArchive;

/**
 * SEC-03 / FR-UPL-02: pemeriksaan file berdasarkan isi, bukan nama.
 * Ekstensi, MIME dari isi (fileinfo), signature, dan struktur (ZIP untuk DOCX, OLE untuk DOC).
 */
class FileInspector
{
    private const SIG_PDF = '%PDF-';

    private const SIG_ZIP = "PK\x03\x04";

    private const SIG_OLE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    /** Batas pengaman arsip DOCX terhadap zip bomb. */
    private const MAX_ZIP_ENTRIES = 5000;

    private const MAX_ZIP_UNCOMPRESSED = 1024 * 1024 * 1024; // 1 GB

    private const MIME = [
        'pdf' => ['application/pdf', 'application/x-pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office', 'application/octet-stream'],
        'txt' => ['text/plain'],
    ];

    /**
     * @param  list<string>  $allowed  ekstensi yang diizinkan untuk konteks ini (laporan atau KB)
     * @return array{kind: string, mime: string}
     *
     * @throws InvalidDocument
     */
    public function inspect(string $path, string $originalName, array $allowed): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (! in_array($ext, $allowed, true)) {
            throw new InvalidDocument('Format file tidak didukung. Gunakan '.$this->formatList($allowed).'.');
        }
        if (! is_file($path) || filesize($path) === 0) {
            throw new InvalidDocument('File kosong atau tidak dapat dibaca.');
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, self::MIME[$ext], true)) {
            throw $this->mismatch($ext);
        }

        $head = (string) file_get_contents($path, false, null, 0, 8);
        match ($ext) {
            'pdf' => $this->checkPdf($path, $head),
            'docx' => $this->checkDocx($path, $head),
            'doc' => $this->checkDoc($path, $head),
            'txt' => $this->checkText($path),
        };

        return ['kind' => $ext, 'mime' => $mime];
    }

    private function checkPdf(string $path, string $head): void
    {
        if (! str_starts_with($head, self::SIG_PDF)) {
            throw $this->mismatch('pdf');
        }
        // Struktur dasar: akhir file memuat penanda %%EOF.
        $size = filesize($path);
        $tail = (string) file_get_contents($path, false, null, max(0, $size - 2048));
        if (! str_contains($tail, '%%EOF')) {
            throw new InvalidDocument('File PDF tidak lengkap atau rusak.');
        }
    }

    private function checkDocx(string $path, string $head): void
    {
        if (str_starts_with($head, self::SIG_OLE)) {
            // DOCX terenkripsi disimpan sebagai kontainer OLE (EncryptedPackage).
            throw new InvalidDocument('Dokumen terproteksi kata sandi tidak dapat diproses.');
        }
        if (! str_starts_with($head, self::SIG_ZIP)) {
            throw $this->mismatch('docx');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidDocument('File DOCX bukan arsip yang valid.');
        }
        try {
            if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw new InvalidDocument('Struktur file DOCX tidak wajar.');
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    throw new InvalidDocument('File DOCX bukan arsip yang valid.');
                }
                $name = $stat['name'];
                if (str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
                    throw new InvalidDocument('Struktur file DOCX tidak wajar.');
                }
                $total += $stat['size'];
                if ($total > self::MAX_ZIP_UNCOMPRESSED) {
                    throw new InvalidDocument('Isi file DOCX terlalu besar untuk diproses.');
                }
            }
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('word/document.xml') === false) {
                throw new InvalidDocument('File bukan dokumen Word (DOCX) yang valid.');
            }
        } finally {
            $zip->close();
        }
    }

    private function checkDoc(string $path, string $head): void
    {
        if (! str_starts_with($head, self::SIG_OLE)) {
            throw $this->mismatch('doc');
        }
        // Dokumen Word 97-2003 memiliki stream "WordDocument" di direktori OLE (nama UTF-16LE).
        $needle = mb_convert_encoding('WordDocument', 'UTF-16LE', 'UTF-8');
        $found = false;
        $fh = fopen($path, 'rb');
        try {
            $carry = '';
            while (! feof($fh)) {
                $chunk = $carry.fread($fh, 1 << 20);
                if (str_contains($chunk, $needle)) {
                    $found = true;
                    break;
                }
                $carry = substr($chunk, -strlen($needle));
            }
        } finally {
            fclose($fh);
        }
        if (! $found) {
            // Kontainer OLE tanpa stream WordDocument: bukan DOC, atau DOCX terenkripsi.
            throw new InvalidDocument('File bukan dokumen Word (DOC) yang valid atau terproteksi kata sandi.');
        }
    }

    private function checkText(string $path): void
    {
        $sample = (string) file_get_contents($path, false, null, 0, 1 << 16);
        // Sampel bisa terpotong di tengah karakter multibyte: toleransi hingga 3 byte di akhir.
        $valid = false;
        for ($cut = 0; $cut <= 3 && ! $valid; $cut++) {
            $valid = mb_check_encoding($cut ? substr($sample, 0, -$cut) : $sample, 'UTF-8');
        }
        if (! $valid || str_contains($sample, "\0")) {
            throw new InvalidDocument('File teks harus berupa teks UTF-8.');
        }
    }

    private function mismatch(string $ext): InvalidDocument
    {
        return new InvalidDocument('Isi file tidak sesuai dengan format '.strtoupper($ext).'.');
    }

    /** @param list<string> $allowed */
    private function formatList(array $allowed): string
    {
        return implode(', ', array_map('strtoupper', $allowed));
    }
}
