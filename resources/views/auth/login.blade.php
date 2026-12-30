<x-guest-layout>
    {{-- Login (DESIGN 19.1) --}}
    <h1 class="text-2xl font-semibold text-ink-950">Masuk</h1>
    <p class="mt-1 text-sm text-ink-500">Aplikasi internal. Gunakan akun Anda sendiri.</p>

    @if (session('status'))
        <div class="mt-5 flex items-center gap-2 rounded-xl bg-[#EFF3F2] px-3.5 py-2.5 text-sm text-ink-700" role="status">
            <x-icon name="info" class="h-4 w-4 shrink-0 text-brand-700" />{{ session('status') }}
        </div>
    @endif

    {{-- Masuk otomatis dari IP terdaftar (fitur demo; config/ip_login.php) --}}
    @if ($ipUser)
        @php $initials = collect(preg_split('~\s+~', trim($ipUser->name)))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode(''); @endphp
        <form method="POST" action="{{ route('login.ip') }}" class="mt-5 rounded-2xl bg-[#EFF3F2] p-4" data-ip-login data-countdown="{{ $ipCountdown }}">
            @csrf
            <div class="flex items-center justify-between gap-2 text-xs">
                <span class="inline-flex items-center gap-1.5 font-semibold text-brand-800"><span class="ping h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Perangkat dikenali</span>
                <span class="font-mono text-ink-500">IP {{ request()->ip() }}</span>
            </div>
            <div class="mt-3 flex items-center gap-3">
                <span class="v2-av h-10 w-10">{{ $initials }}</span>
                <div class="min-w-0 leading-tight">
                    <p class="truncate font-semibold text-ink-950">{{ $ipUser->name }}</p>
                    <p class="text-xs text-ink-500">{{ $ipUser->role->label() }}</p>
                </div>
            </div>
            <button type="submit" class="btn-primary relative mt-4 w-full overflow-hidden">
                <span class="absolute inset-y-0 left-0 bg-white/15" data-countdown-bar style="width: 0"></span>
                <span class="relative">Masuk sebagai {{ $ipUser->name }}</span>
            </button>
            <p class="mt-2 text-center text-xs text-ink-500" data-countdown-text @if (! $ipCountdown) hidden @endif>
                Masuk otomatis dalam <b data-countdown-n>{{ $ipCountdown }}</b> detik.
                <button type="button" class="font-semibold text-brand-700 hover:text-brand-900" data-countdown-cancel>Batal</button>
            </p>
        </form>
        <div class="my-5 flex items-center gap-3 text-xs text-ink-400"><span class="h-px flex-1 bg-ink-900/10"></span>atau masuk dengan akun lain<span class="h-px flex-1 bg-ink-900/10"></span></div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" @class(['space-y-4', 'mt-6' => ! $ipUser]) novalidate>
        @csrf
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" class="input" type="email" name="email" value="{{ old('email') }}" required @unless ($ipUser) autofocus @endunless autocomplete="username">
        </div>
        <div>
            <label for="password" class="label">Kata sandi</label>
            <div class="relative">
                <input id="password" class="input pr-20" type="password" name="password" required autocomplete="current-password">
                <button type="button" class="absolute inset-y-0 right-0 px-4 text-sm font-semibold text-brand-700" data-password-toggle="#password" aria-label="Tampilkan kata sandi">Tampil</button>
            </div>
        </div>
        <x-input-error :messages="$errors->get('email')" />
        <x-input-error :messages="$errors->get('password')" />
        <button type="submit" @class(['w-full !mt-6', 'btn-primary' => ! $ipUser, 'btn-secondary' => $ipUser])>Masuk</button>
        <p class="text-center text-[13px] text-ink-500">Lupa kata sandi? Hubungi Admin untuk reset kata sandi.</p>
    </form>
</x-guest-layout>
