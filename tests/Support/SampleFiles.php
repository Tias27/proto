<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use ZipArchive;

/** File contoh sintetis untuk pengujian unggahan (bukan laporan asli, SEC-16). */
class SampleFiles
{
    public static function pdf(string $name = 'laporan.pdf', string $marker = 'A'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% dummy {$marker}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    public static function docx(string $name = 'laporan.docx', bool $withDocument = true): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>');
        if ($withDocument) {
            $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Dummy</w:t></w:r></w:p></w:body></w:document>');
        }
        $zip->close();
        $content = file_get_contents($tmp);
        @unlink($tmp);

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public static function doc(string $name = 'laporan.doc', bool $wordStream = true): UploadedFile
    {
        $entry = fn (string $n) => str_pad(mb_convert_encoding($n, 'UTF-16LE', 'UTF-8'), 64, "\0");
        $content = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 504)
            .$entry('Root Entry').($wordStream ? $entry('WordDocument') : $entry('Workbook')).str_repeat("\0", 1024);

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public static function text(string $name, string $content = 'bukan dokumen'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }
}
