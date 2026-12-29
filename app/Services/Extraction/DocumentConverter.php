<?php

namespace App\Services\Extraction;

use Illuminate\Support\Facades\File;

/** DOC-03: konversi dokumen dengan LibreOffice headless dan batas waktu. */
class DocumentConverter
{
    public function __construct(private readonly CliRunner $cli) {}

    /**
     * @param  string  $target  ekstensi tujuan: docx, pdf, doc
     * @return string path file hasil
     *
     * @throws ExtractionFailed
     */
    public function convert(string $source, string $target, string $outDir): string
    {
        File::ensureDirectoryExists(config('documents.soffice_profile'));
        $profile = 'file:///'.ltrim(str_replace('\\', '/', config('documents.soffice_profile')), '/');

        $this->cli->run('soffice', [
            '-env:UserInstallation='.$profile,
            '--headless', '--norestore', '--nolockcheck', '--nodefault',
            '--convert-to', $target,
            '--outdir', $outDir,
            $source,
        ]);

        $out = rtrim($outDir, '/\\').DIRECTORY_SEPARATOR.pathinfo($source, PATHINFO_FILENAME).'.'.$target;
        if (! is_file($out) || filesize($out) === 0) {
            // LibreOffice dapat keluar dengan kode 0 walau file tidak terbaca.
            throw ExtractionFailed::unreadable('Konversi LibreOffice tidak menghasilkan file.');
        }

        return $out;
    }
}
