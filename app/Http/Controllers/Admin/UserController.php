<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Users\UserAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

// DESIGN 19.9: manajemen pengguna (FR-USR-01 sampai FR-USR-03, FR-AUT-03).
class UserController extends Controller
{
    public function __construct(private readonly UserAdminService $service) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);
        $filters = $request->validate([
            'role' => ['nullable', Rule::enum(Role::class)],
            'status' => ['nullable', 'in:active,inactive'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $users = User::query()
            ->when($filters['role'] ?? null, fn ($q, $r) => $q->where('role', $r))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->where('is_active', true))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.users.index', ['users' => $users, 'filters' => $filters, 'roles' => Role::cases()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);
        $data = $request->validateWithBag('createUser', [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        [$user, $temp] = $this->service->create($data);

        return redirect()->route('admin.users.index')
            ->with('success', "Akun {$user->email} dibuat.")
            ->with('temp_password', ['email' => $user->email, 'password' => $temp]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        $data = $request->validateWithBag('editUser', [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::enum(Role::class)],
            'is_active' => ['required', 'boolean'],
        ]);

        $check = Gate::inspect('changeRole', [$user, $data['role']]);
        if ($check->denied()) {
            throw ValidationException::withMessages(['role' => $check->message()])->errorBag('editUser');
        }
        if (! $data['is_active'] && $user->is_active && Gate::inspect('deactivate', $user)->denied()) {
            throw ValidationException::withMessages(['is_active' => Gate::inspect('deactivate', $user)->message()])->errorBag('editUser');
        }

        $this->service->update($user, $data);

        return redirect()->route('admin.users.index')->with('success', "Data akun {$user->email} diperbarui.");
    }

    public function deactivate(User $user): RedirectResponse
    {
        $check = Gate::inspect('deactivate', $user);
        if ($check->denied()) {
            return back()->with('error', $check->message() ?: 'Aksi tidak diizinkan.');
        }
        $this->service->deactivate($user);

        return back()->with('success', "Akun {$user->email} dinonaktifkan. Riwayat laporannya tetap tersimpan.");
    }

    public function resetPassword(User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        $temp = $this->service->resetPassword($user);

        return back()->with('success', "Kata sandi {$user->email} diatur ulang.")
            ->with('temp_password', ['email' => $user->email, 'password' => $temp]);
    }
}
