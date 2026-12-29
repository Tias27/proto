<?php

namespace App\Policies;

use App\Models\KbDocument;
use App\Models\User;

// DESIGN 12.3: hanya Admin yang dapat mengelola objek ini.
class KbDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, KbDocument $model): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, KbDocument $model): bool
    {
        return $user->isAdmin();
    }
}
