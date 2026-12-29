<x-app-layout :title="$profile->name.' v'.$profile->version">
    <nav class="mb-2 text-sm"><a href="{{ route('admin.templates.index') }}" class="link">&larr; Profil template</a></nav>
    <x-page-header :title="$profile->name.' v'.$profile->version" :subtitle="($profile->is_active ? 'Aktif' : 'Tidak aktif').' · dibuat '.\App\Support\Display::datetime($profile->created_at).($profile->creator ? ' oleh '.$profile->creator->name : ' oleh sistem (seeder)')">
        <a href="{{ route('admin.templates.export', $profile) }}" class="btn-secondary"><x-icon name="download" class="h-4 w-4" />Unduh JSON</a>
        <a href="{{ route('admin.templates.index', ['base' => $profile->id]) }}#editor" class="btn-secondary"><x-icon name="pencil" class="h-4 w-4" />Buat versi baru</a>
        @unless ($profile->is_active)
            <form method="POST" action="{{ route('admin.templates.activate', $profile) }}" data-confirm="Aktifkan profil ini? Profil aktif lain dinonaktifkan dan perubahan berlaku untuk ekstraksi berikutnya.">
                @csrf
                <button class="btn-primary">Aktifkan</button>
            </form>
        @endunless
    </x-page-header>

    <div class="space-y-4">
        @if ($profile->is_dummy)
            <x-warning-banner title="Profil DUMMY">Disusun dari format finding contoh, bukan standar perusahaan. Ganti setelah laporan contoh asli tersedia.</x-warning-banner>
        @endif
        <p class="text-sm text-slate-600">Dipakai oleh {{ $usage }} hasil ekstraksi.</p>
        <section class="card p-4">
            <h2 class="text-sm font-semibold mb-2">Konfigurasi</h2>
            <pre class="overflow-x-auto rounded bg-slate-50 p-3 text-xs ring-1 ring-slate-200">{{ $json }}</pre>
        </section>
    </div>
</x-app-layout>
