<h2 class="text-base font-semibold">Ganti kata sandi</h2>
<p class="mt-1 text-sm text-slate-600">Minimal 10 karakter, berisi huruf besar, huruf kecil, dan angka.</p>
<form method="post" action="{{ route('password.update') }}" class="mt-4 space-y-4">
    @csrf
    @method('put')
    <div>
        <label for="current_password" class="label">Kata sandi saat ini</label>
        <input id="current_password" name="current_password" type="password" class="input" autocomplete="current-password" required>
        <x-input-error :messages="$errors->updatePassword->get('current_password')" />
    </div>
    <div>
        <label for="password" class="label">Kata sandi baru</label>
        <input id="password" name="password" type="password" class="input" autocomplete="new-password" required>
        <x-input-error :messages="$errors->updatePassword->get('password')" />
    </div>
    <div>
        <label for="password_confirmation" class="label">Ulangi kata sandi baru</label>
        <input id="password_confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password" required>
        <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" />
    </div>
    <button type="submit" class="btn-primary">Simpan kata sandi</button>
</form>
