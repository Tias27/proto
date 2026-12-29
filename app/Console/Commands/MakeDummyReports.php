<?php

namespace App\Console\Commands;

use App\Services\Dummy\DummyReportBuilder;
use Illuminate\Console\Command;

/** Membuat laporan dummy untuk diunggah manual saat pengujian (SEC-16). Tidak menyentuh database. */
class MakeDummyReports extends Command
{
    protected $signature = 'reports:dummy {--out= : Folder tujuan (default storage/app/dummy-reports)}';

    protected $description = 'Membuat laporan pentest DATA DUMMY (DOCX, DOC, PDF, PDF scan) untuk pengujian.';

    public function handle(DummyReportBuilder $builder): int
    {
        $out = $this->option('out') ?: storage_path('app/dummy-reports');
        $this->info('Membuat laporan dummy di '.$out.' ...');
        foreach ($builder->build($out) as $file) {
            $this->line(' - '.basename($file).' ('.number_format(filesize($file) / 1024, 1).' KB)');
        }
        $this->info('Selesai. Seluruh isi dokumen adalah DATA DUMMY.');

        return self::SUCCESS;
    }
}
