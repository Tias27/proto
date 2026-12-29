<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * FR-AUD-01, FR-AUD-02: penulisan audit log append-only.
 * Jangan pernah memasukkan isi laporan, kata sandi, atau API key ke before/after (SEC-07, PRD 17.2).
 */
class AuditLogger
{
    public function log(
        string $action,
        Model|string|null $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?int $reportId = null,
        ?int $actorId = null,
    ): AuditLog {
        [$type, $id] = match (true) {
            $subject instanceof Model => [class_basename($subject), $subject->getKey()],
            is_string($subject) => [$subject, null],
            default => [null, null],
        };

        $request = app()->runningInConsole() ? null : Request::instance();

        return AuditLog::create([
            'actor_id' => $actorId ?? Auth::id(),
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => $id,
            'report_id' => $reportId,
            'before' => $before,
            'after' => $after,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : 'console',
        ]);
    }
}
