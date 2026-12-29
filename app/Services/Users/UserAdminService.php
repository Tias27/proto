<?php

namespace App\Services\Users;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserAdminService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{0: User, 1: string} pengguna baru dan kata sandi sementara (ditampilkan sekali). */
    public function create(array $data): array
    {
        $temp = $this->temporaryPassword();
        $user = DB::transaction(function () use ($data, $temp) {
            $user = User::create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'role' => $data['role'],
                'is_active' => true,
                'password' => $temp,
                'must_change_password' => true,
            ]);
            $this->audit->log('user.created', $user, after: $this->snapshot($user));

            return $user;
        });

        return [$user, $temp];
    }

    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            $before = $this->snapshot($user);
            $user->fill([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'role' => $data['role'],
                'is_active' => (bool) $data['is_active'],
            ])->save();
            if (! $user->is_active) {
                $this->endSessions($user);
            }
            $this->audit->log($before['role'] !== $user->role->value ? 'user.role_changed' : 'user.updated', $user,
                before: $before, after: $this->snapshot($user));

            return $user;
        });
    }

    public function deactivate(User $user): void
    {
        DB::transaction(function () use ($user) {
            $before = $this->snapshot($user);
            $user->forceFill(['is_active' => false])->save();
            $this->endSessions($user);
            $this->audit->log('user.deactivated', $user, before: $before, after: $this->snapshot($user));
        });
    }

    /** FR-AUT-03: kata sandi sementara tidak pernah disimpan dalam teks biasa atau dicatat di log. */
    public function resetPassword(User $user): string
    {
        $temp = $this->temporaryPassword();
        DB::transaction(function () use ($user, $temp) {
            $user->forceFill(['password' => $temp, 'must_change_password' => true])->save();
            $this->endSessions($user);
            $this->audit->log('user.password_reset', $user);
        });

        return $temp;
    }

    private function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    private function snapshot(User $user): array
    {
        return ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value, 'is_active' => $user->is_active];
    }

    private function temporaryPassword(): string
    {
        // Memenuhi Password::defaults(): huruf besar, huruf kecil, angka, minimal 10 karakter.
        return Str::upper(Str::random(3)).Str::lower(Str::random(5)).random_int(100, 999).'#'.Str::random(3);
    }
}
