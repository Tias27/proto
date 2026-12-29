<?php

namespace App\Listeners;

use App\Events\RevisionQueued;
use App\Jobs\ExtractReportJob;

/** Revisi baru atau diproses ulang: kirim job ekstraksi (DESIGN 5.2 langkah 1). */
class QueueExtraction
{
    public function handle(RevisionQueued $event): void
    {
        ExtractReportJob::dispatch($event->revisionId);
    }
}
