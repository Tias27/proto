<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ekstraksi revisi selesai; laporan berstatus VALIDATING (DESIGN 5.2 langkah 6).
 * Listener validasi AI (ValidateReportJob) didaftarkan pada tahap validasi.
 */
class ExtractionCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $revisionId) {}
}
