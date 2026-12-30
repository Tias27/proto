<x-app-layout title="Profil">
    <x-page-header title="Profil" subtitle="Data akun dikelola Admin. Anda dapat mengganti kata sandi sendiri di sini." />
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card p-6 sm:p-7">
            @php $initials = collect(preg_split('~\s+~', trim($user->name)))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode(''); @endphp
            <div class="flex items-center gap-4">
                <span class="grid h-16 w-16 shrink-0 place-items-center rounded-full bg-brand-100 text-xl font-extrabold text-brand-800" aria-hidden="true">{{ $initials }}</span>
                <div class="min-w-0">
                    <h2 class="text-lg font-bold">Akun</h2>
                    <p class="text-sm text-ink-500 truncate">{{ $user->name }}</p>
                </div>
            </div>
            <dl class="mt-6 grid gap-4 sm:grid-cols-2 text-sm">
                <div><dt class="text-ink-600">Nama</dt><dd class="font-medium">{{ $user->name }}</dd></div>
                <div><dt class="text-ink-600">Email</dt><dd class="font-medium break-all">{{ $user->email }}</dd></div>
                <div><dt class="text-ink-600">Role</dt><dd class="font-medium">{{ $user->role->label() }}</dd></div>
                <div><dt class="text-ink-600">Login terakhir</dt><dd class="font-medium">@dt($user->last_login_at)</dd></div>
            </dl>
        </section>
        <section class="card p-6 sm:p-7">
            @include('profile.partials.update-password-form')
        </section>
    </div>
</x-app-layout>
