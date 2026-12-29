<?php

namespace App\Policies;

use App\Models\ValidationRule;
use App\Models\User;

// DESIGN 12.3: hanya Admin yang dapat mengelola objek ini.
class ValidationRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, ValidationRule $model): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, ValidationRule $model): bool
    {
        return $user->isAdmin();
    }
}
