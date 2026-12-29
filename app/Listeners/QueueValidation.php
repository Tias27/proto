<?php

namespace App\Listeners;

use App\Events\ExtractionCompleted;
use App\Jobs\ValidateReportJob;

/** Ekstraksi selesai: lanjutkan ke pipeline validasi (DESIGN 14), diawali sensor data. */
class QueueValidation
{
    public function handle(ExtractionCompleted $event): void
    {
        ValidateReportJob::dispatch($event->revisionId);
    }
}
