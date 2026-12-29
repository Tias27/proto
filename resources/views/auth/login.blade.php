<x-guest-layout>
    {{-- Login (DESIGN 19.1) --}}
    @if (session('status'))
        <div class="mb-4 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-800 ring-1 ring-slate-200" role="status">{{ session('status') }}</div>
    @endif
    <form method="POST" action="{{ route('login.store') }}" class="space-y-4" novalidate>
        @csrf
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" class="input" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        </div>
        <div>
            <label for="password" class="label">Kata sandi</label>
            <div class="relative">
                <input id="password" class="input pr-20" type="password" name="password" required autocomplete="current-password">
                <button type="button" class="absolute inset-y-0 right-0 px-3 text-sm text-indigo-600" data-password-toggle="#password" aria-label="Tampilkan kata sandi">Tampil</button>
            </div>
        </div>
        <x-input-error :messages="$errors->get('email')" />
        <x-input-error :messages="$errors->get('password')" />
        <button type="submit" class="btn-primary w-full">Masuk</button>
        <p class="text-center text-xs text-slate-600">Lupa kata sandi? Hubungi Admin untuk reset kata sandi.</p>
    </form>
</x-guest-layout>
