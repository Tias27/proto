<x-app-layout title="Profil">
    <x-page-header title="Profil" subtitle="Data akun dikelola Admin. Anda dapat mengganti kata sandi sendiri di sini." />
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card p-6">
            <h2 class="text-base font-semibold">Akun</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div><dt class="text-slate-600">Nama</dt><dd class="font-medium">{{ $user->name }}</dd></div>
                <div><dt class="text-slate-600">Email</dt><dd class="font-medium break-all">{{ $user->email }}</dd></div>
                <div><dt class="text-slate-600">Role</dt><dd class="font-medium">{{ $user->role->label() }}</dd></div>
                <div><dt class="text-slate-600">Login terakhir</dt><dd class="font-medium">@dt($user->last_login_at)</dd></div>
            </dl>
        </section>
        <section class="card p-6">
            @include('profile.partials.update-password-form')
        </section>
    </div>
</x-app-layout>
