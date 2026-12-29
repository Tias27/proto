<div class="flex flex-wrap gap-2">
    <button type="button" class="btn-secondary btn-sm" data-dialog-open="#dlg-edit-{{ $u->id }}"><x-icon name="pencil" class="h-4 w-4" />Ubah</button>
    <form method="POST" action="{{ route('admin.users.reset-password', $u) }}" data-confirm="Atur ulang kata sandi {{ $u->email }}? Sesi aktif pengguna akan diakhiri.">
        @csrf<button class="btn-secondary btn-sm"><x-icon name="key" class="h-4 w-4" />Reset sandi</button>
    </form>
    @if ($u->is_active)
        <form method="POST" action="{{ route('admin.users.deactivate', $u) }}" data-confirm="Nonaktifkan akun {{ $u->email }}? Riwayat laporan tetap tersimpan.">
            @csrf<button class="btn-secondary btn-sm">Nonaktifkan</button>
        </form>
    @endif
</div>
