<x-guest-layout>
    {{-- Login (DESIGN 19.1) --}}
    <h1 class="text-3xl font-extrabold tracking-tight text-ink-900">Masuk</h1>
    <p class="mt-1.5 mb-8 text-sm text-ink-500">Aplikasi internal. Gunakan akun Anda sendiri.</p>
    @if (session('status'))
        <div class="mb-4 rounded-2xl bg-mist px-4 py-3 text-sm text-ink-800" role="status">{{ session('status') }}</div>
    @endif
    <form method="POST" action="{{ route('login.store') }}" class="space-y-5" novalidate>
        @csrf
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" class="input" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        </div>
        <div>
            <label for="password" class="label">Kata sandi</label>
            <div class="relative">
                <input id="password" class="input pr-20" type="password" name="password" required autocomplete="current-password">
                <button type="button" class="absolute inset-y-0 right-0 px-4 text-sm font-bold text-brand-700" data-password-toggle="#password" aria-label="Tampilkan kata sandi">Tampil</button>
            </div>
        </div>
        <x-input-error :messages="$errors->get('email')" />
        <x-input-error :messages="$errors->get('password')" />
        <button type="submit" class="btn-primary w-full !mt-6">Masuk</button>
        <p class="text-center text-sm text-ink-500">Lupa kata sandi? Hubungi Admin untuk reset kata sandi.</p>
    </form>
</x-guest-layout>
