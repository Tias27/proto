<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Revisi baru masuk antrean pemrosesan (FR-UPL-01, status QUEUED).
 * Listener pipeline ekstraksi didaftarkan di tahap ekstraksi (DESIGN 5.2).
 */
class RevisionQueued implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $revisionId) {}
}
