<?php

namespace App\Listeners;

use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;

// FR-AUD-02: login, gagal login, dan logout tercatat di audit log.
class RecordAuthEvents
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function onLogin(Login $event): void
    {
        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
        $this->audit->log('auth.login', $event->user, actorId: $event->user->getAuthIdentifier());
    }

    public function onFailed(Failed $event): void
    {
        $this->audit->log('auth.login_failed', 'User', after: [
            'email' => mb_strtolower((string) ($event->credentials['email'] ?? '')),
        ], actorId: $event->user?->getAuthIdentifier());
    }

    public function onLockout(Lockout $event): void
    {
        $this->audit->log('auth.lockout', 'User', after: [
            'email' => mb_strtolower((string) $event->request->input('email')),
        ]);
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user) {
            $this->audit->log('auth.logout', $event->user, actorId: $event->user->getAuthIdentifier());
        }
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Failed::class => 'onFailed',
            Lockout::class => 'onLockout',
            Logout::class => 'onLogout',
        ];
    }
}
