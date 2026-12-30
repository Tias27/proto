<x-app-layout title="Pengguna">
    <x-page-header title="Pengguna" subtitle="Kelola akun, role, dan status. Satu role per akun.">
        <button type="button" class="btn-primary" data-dialog-open="#dlg-create-user"><x-icon name="plus" class="h-4 w-4" />Tambah pengguna</button>
    </x-page-header>

    @if ($tp = session('temp_password'))
        <div class="mb-4 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200" role="alert">
            <p class="font-semibold">Kata sandi sementara untuk {{ $tp['email'] }}</p>
            <p class="mt-1">Salin dan serahkan secara langsung. Kata sandi ini hanya ditampilkan sekali dan wajib diganti saat login pertama.</p>
            <p class="mt-2 font-mono text-base select-all bg-white rounded px-2 py-1 inline-block ring-1 ring-amber-200">{{ $tp['password'] }}</p>
        </div>
    @endif
    @if ($errors->editUser->any())
        <div class="mb-4 rounded-md bg-ink-100 px-4 py-3 text-sm ring-1 ring-ink-300" role="alert">
            @foreach ($errors->editUser->all() as $e)<p>{{ $e }}</p>@endforeach
        </div>
    @endif

    <form method="GET" class="card p-5 mb-4 grid gap-3 md:grid-cols-4" role="search">
        <div class="md:col-span-2">
            <label class="label" for="q">Cari nama atau email</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="input">
        </div>
        <div>
            <label class="label" for="f-role">Role</label>
            <select id="f-role" name="role" class="input" data-autosubmit>
                <option value="">Semua</option>
                @foreach ($roles as $r)<option value="{{ $r->value }}" @selected(($filters['role'] ?? '') === $r->value)>{{ $r->label() }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="label" for="f-status">Status</label>
            <select id="f-status" name="status" class="input" data-autosubmit>
                <option value="">Semua</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
            </select>
        </div>
    </form>

    <section class="card">
        @if ($users->isEmpty())
            <x-empty-state title="Tidak ada pengguna yang cocok dengan filter." icon="users" />
        @else
            <div class="hidden md:block table-wrap">
                <table class="table">
                    <thead><tr><th>Nama</th><th>Email</th><th>Role</th><th>Status</th><th>Login terakhir</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody class="divide-y divide-ink-100 bg-white">
                    @foreach ($users as $u)
                        <tr>
                            <td class="font-medium">{{ $u->name }}</td>
                            <td class="break-all">{{ $u->email }}</td>
                            <td>{{ $u->role->label() }}</td>
                            <td>@include('admin.users.partials.status', ['u' => $u])</td>
                            <td class="whitespace-nowrap">@dt($u->last_login_at)</td>
                            <td>@include('admin.users.partials.actions', ['u' => $u])</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <ul class="md:hidden divide-y divide-ink-100">
                @foreach ($users as $u)
                    <li class="p-4 space-y-2">
                        <div class="flex justify-between gap-2"><span class="font-medium">{{ $u->name }}</span>@include('admin.users.partials.status', ['u' => $u])</div>
                        <p class="text-xs text-ink-600 break-all">{{ $u->email }} · {{ $u->role->label() }}</p>
                        @include('admin.users.partials.actions', ['u' => $u])
                    </li>
                @endforeach
            </ul>
            @if ($users->hasPages())<div class="px-5 py-3 border-t border-ink-100">{{ $users->links() }}</div>@endif
        @endif
    </section>

    @push('dialogs')
        <dialog id="dlg-create-user" class="modal" @if ($errors->createUser->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('admin.users.store') }}" class="p-6 space-y-4">
                @csrf
                <h2 class="text-base font-extrabold">Tambah pengguna</h2>
                <p class="text-sm text-ink-600">Kata sandi sementara dibuat otomatis dan ditampilkan sekali.</p>
                <div><label class="label" for="c-name">Nama</label><input id="c-name" name="name" class="input" value="{{ old('name') }}" required>
                    <x-input-error :messages="$errors->createUser->get('name')" /></div>
                <div><label class="label" for="c-email">Email</label><input id="c-email" name="email" type="email" class="input" value="{{ old('email') }}" required>
                    <x-input-error :messages="$errors->createUser->get('email')" /></div>
                <div><label class="label" for="c-role">Role</label>
                    <select id="c-role" name="role" class="input" required>
                        @foreach ($roles as $r)<option value="{{ $r->value }}" @selected(old('role') === $r->value)>{{ $r->label() }}</option>@endforeach
                    </select><x-input-error :messages="$errors->createUser->get('role')" /></div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="btn-secondary" data-dialog-close>Batal</button>
                    <button type="submit" class="btn-primary">Simpan</button>
                </div>
            </form>
        </dialog>
        @foreach ($users as $u)
            <dialog id="dlg-edit-{{ $u->id }}" class="modal">
                <form method="POST" action="{{ route('admin.users.update', $u) }}" class="p-6 space-y-4">
                    @csrf @method('PATCH')
                    <h2 class="text-base font-extrabold">Ubah pengguna</h2>
                    <div><label class="label" for="e-name-{{ $u->id }}">Nama</label><input id="e-name-{{ $u->id }}" name="name" class="input" value="{{ $u->name }}" required></div>
                    <div><label class="label" for="e-email-{{ $u->id }}">Email</label><input id="e-email-{{ $u->id }}" name="email" type="email" class="input" value="{{ $u->email }}" required></div>
                    <div><label class="label" for="e-role-{{ $u->id }}">Role</label>
                        <select id="e-role-{{ $u->id }}" name="role" class="input">
                            @foreach ($roles as $r)<option value="{{ $r->value }}" @selected($u->role === $r)>{{ $r->label() }}</option>@endforeach
                        </select></div>
                    <div><label class="label" for="e-active-{{ $u->id }}">Status</label>
                        <select id="e-active-{{ $u->id }}" name="is_active" class="input">
                            <option value="1" @selected($u->is_active)>Aktif</option>
                            <option value="0" @selected(! $u->is_active)>Nonaktif</option>
                        </select></div>
                    @if ($u->isAdmin() && \App\Policies\UserPolicy::isLastActiveAdmin($u))
                        <x-warning-banner>Ini admin aktif terakhir. Role dan status tidak dapat diubah agar sistem tetap memiliki admin.</x-warning-banner>
                    @endif
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="btn-secondary" data-dialog-close>Batal</button>
                        <button type="submit" class="btn-primary">Simpan</button>
                    </div>
                </form>
            </dialog>
        @endforeach
    @endpush
</x-app-layout>
