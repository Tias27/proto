<?php

namespace App\Console\Commands;

use App\Services\Retention\RetentionPurger;
use Illuminate\Console\Command;

/** FR-RET-02: hapus file yang melewati masa simpan. Dijadwalkan harian (routes/console.php). */
class PurgeExpiredFiles extends Command
{
    protected $signature = 'retention:purge {--dry-run : Hanya hitung, tidak menghapus}';

    protected $description = 'Hapus file laporan dan gambar yang melewati masa simpan (FR-RET-02)';

    public function handle(RetentionPurger $purger): int
    {
        $days = $purger->durations();
        foreach (RetentionPurger::CATEGORIES as $key => $label) {
            $this->line($label.': '.($days[$key] ? $days[$key].' hari' : 'belum ditetapkan, tidak dihapus'));
        }
        if ($days['validation_results_days']) {
            $this->warn('Hasil validasi tidak dihapus: cara penanganannya (simpan atau anonimkan) belum diputuskan (FR-RET-02, T-05).');
        }

        $dry = (bool) $this->option('dry-run');
        $counts = $purger->purge($dry);
        $verb = $dry ? 'akan dihapus' : 'dihapus';
        $this->info("{$counts['report_files']} file laporan dan {$counts['images']} gambar {$verb}.");

        return self::SUCCESS;
    }
}
