<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    /** FR-USR-02: tidak boleh menghapus seluruh admin aktif. */
    public function changeRole(User $user, User $target, string $newRole): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny();
        }
        if ($target->isAdmin() && $target->is_active && $newRole !== Role::Admin->value && self::isLastActiveAdmin($target)) {
            return Response::deny('Tidak dapat mengubah role admin aktif terakhir.');
        }

        return Response::allow();
    }

    public function deactivate(User $user, User $target): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny();
        }
        if ($target->isAdmin() && $target->is_active && self::isLastActiveAdmin($target)) {
            return Response::deny('Tidak dapat menonaktifkan admin aktif terakhir.');
        }

        return Response::allow();
    }

    public static function isLastActiveAdmin(User $target): bool
    {
        return ! User::where('role', Role::Admin->value)->where('is_active', true)->whereKeyNot($target->id)->exists();
    }
}
