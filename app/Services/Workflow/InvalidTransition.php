<?php

namespace App\Services\Workflow;

use App\Enums\ReportStatus;
use RuntimeException;

// Konflik status: dipetakan ke HTTP 409 (DESIGN 11.4).
class InvalidTransition extends RuntimeException
{
    public function __construct(public readonly ReportStatus $from, public readonly ReportStatus $to, ?string $message = null)
    {
        parent::__construct($message ?? "Status laporan tidak dapat diubah dari {$from->label()} ke {$to->label()}.");
    }
}
