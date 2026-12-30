<?php

namespace Tests\Unit;

use App\Enums\ReportStatus as S;
use App\Services\Workflow\ReportWorkflow;
use Tests\TestCase;

// PRD 16.2: tabel transisi (mode review aktif, lihat phpunit.xml; mode tanpa reviewer di ReviewDisabledTest).
class ReportWorkflowTest extends TestCase
{
    public function test_allowed_transitions_follow_prd_table(): void
    {
        $allowed = [
            [S::Queued, S::Extracting], [S::Extracting, S::Validating], [S::Extracting, S::Failed],
            [S::Validating, S::Returned], [S::Validating, S::PendingReview], [S::Validating, S::Failed],
            [S::PendingReview, S::InReview], [S::InReview, S::PendingReview], [S::Returned, S::InReview],
            [S::InReview, S::Approved], [S::InReview, S::Returned], [S::Returned, S::Queued], [S::Failed, S::Queued],
        ];
        foreach ($allowed as [$from, $to]) {
            $this->assertTrue(ReportWorkflow::allowed($from, $to), "{$from->value} -> {$to->value}");
        }
    }

    public function test_forbidden_transitions(): void
    {
        foreach (S::cases() as $to) {
            $this->assertFalse(ReportWorkflow::allowed(S::Approved, $to), 'APPROVED adalah status akhir');
        }
        $this->assertFalse(ReportWorkflow::allowed(S::Validating, S::Approved), 'AI tidak dapat menyetujui');
        $this->assertFalse(ReportWorkflow::allowed(S::PendingReview, S::Approved), 'harus diklaim dulu');
        $this->assertFalse(ReportWorkflow::allowed(S::Queued, S::PendingReview));
    }
}
