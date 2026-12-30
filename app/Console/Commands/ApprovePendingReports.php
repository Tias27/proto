<?php

namespace App\Console\Commands;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Services\Workflow\ReportWorkflow;
use Illuminate\Console\Command;

/**
 * Peralihan ke mode tanpa reviewer: laporan PENDING_REVIEW yang tertinggal dari mode review tidak akan pernah diambil
 * reviewer. Laporan tersebut tidak punya finding MAJOR (BR-01), sehingga dinyatakan lolos pemeriksaan (APPROVED sumber AI)
 * lewat state machine, dengan satu entri audit log per laporan. IN_REVIEW tidak disentuh karena sedang dipegang reviewer.
 */
class ApprovePendingReports extends Command
{
    protected $signature = 'reports:approve-pending {--force : Jalankan tanpa konfirmasi}';

    protected $description = 'Mode tanpa reviewer: laporan yang menunggu review dinyatakan lolos pemeriksaan';

    public function handle(ReportWorkflow $workflow): int
    {
        if (ReportWorkflow::reviewEnabled()) {
            $this->error('Tahap reviewer masih aktif (REVIEW_ENABLED=true). Perintah ini hanya untuk mode tanpa reviewer.');

            return self::FAILURE;
        }

        $reports = Report::where('status', ReportStatus::PendingReview->value)->get();
        $inReview = Report::where('status', ReportStatus::InReview->value)->count();
        if ($reports->isEmpty()) {
            $this->info('Tidak ada laporan yang menunggu review.');
        } elseif ($this->option('force') || $this->confirm($reports->count().' laporan akan dinyatakan lolos pemeriksaan. Lanjutkan?', true)) {
            foreach ($reports as $report) {
                $workflow->transition($report, ReportStatus::Approved,
                    attributes: ['status_source' => 'ai'],
                    action: 'report.approved_without_review',
                );
            }
            $this->info($reports->count().' laporan dinyatakan lolos pemeriksaan.');
        }
        if ($inReview) {
            $this->warn($inReview.' laporan masih berstatus sedang direview dan tidak diubah.');
        }

        return self::SUCCESS;
    }
}
