<?php

namespace App\Policies;

use App\Models\TemplateProfile;
use App\Models\User;

// DESIGN 12.3: hanya Admin yang dapat mengelola objek ini.
class TemplateProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, TemplateProfile $model): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, TemplateProfile $model): bool
    {
        return $user->isAdmin();
    }
}
