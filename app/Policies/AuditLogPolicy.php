<?php

namespace App\Policies;

use App\Models\AuditLog;
use App\Models\User;

// DESIGN 12.3: hanya Admin yang dapat mengelola objek ini.
class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, AuditLog $model): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, AuditLog $model): bool
    {
        return $user->isAdmin();
    }
}
