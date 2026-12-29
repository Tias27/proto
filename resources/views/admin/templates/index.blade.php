<x-app-layout title="Profil Template">
    {{-- DESIGN 19.11, FR-EXT-07: profil template segmentasi finding --}}
    <x-page-header title="Profil template" subtitle="Aturan pemisahan laporan menjadi finding. Profil aktif dipakai untuk ekstraksi berikutnya." />

    <div class="space-y-4">
        <x-warning-banner title="Perubahan berlaku untuk ekstraksi berikutnya">
            Hasil ekstraksi revisi yang sudah ada tidak berubah. Profil berlabel DUMMY disusun dari format finding contoh, bukan standar perusahaan.
        </x-warning-banner>

        <section class="card">
            <h2 class="px-4 py-3 border-b border-slate-200 text-sm font-semibold">Versi profil</h2>
            @if ($profiles->isEmpty())
                <x-empty-state title="Belum ada profil template." description="Ekstraksi akan gagal sampai satu profil diaktifkan." icon="template" />
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th scope="col">Nama</th><th scope="col">Versi</th><th scope="col">Status</th><th scope="col">Dibuat</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($profiles as $p)
                            <tr>
                                <td class="font-medium">{{ $p->name }} @if ($p->is_dummy)<span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-900">DUMMY</span>@endif</td>
                                <td class="tabular-nums">v{{ $p->version }}</td>
                                <td>@if ($p->is_active)<span class="text-emerald-800 font-medium">Aktif</span>@else<span class="text-slate-600">Tidak aktif</span>@endif</td>
                                <td class="whitespace-nowrap">@dt($p->created_at)</td>
                                <td class="whitespace-nowrap text-right space-x-2">
                                    <a href="{{ route('admin.templates.show', $p) }}" class="btn-secondary btn-sm">Lihat</a>
                                    <a href="{{ route('admin.templates.index', ['base' => $p->id]) }}#editor" class="btn-secondary btn-sm">Jadikan dasar versi baru</a>
                                    @unless ($p->is_active)
                                        <form method="POST" action="{{ route('admin.templates.activate', $p) }}" class="inline" data-confirm="Aktifkan {{ $p->name }} v{{ $p->version }}? Profil aktif lain dinonaktifkan dan perubahan berlaku untuk ekstraksi berikutnya.">
                                            @csrf
                                            <button class="btn-primary btn-sm">Aktifkan</button>
                                        </form>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="card p-4" id="editor">
            <h2 class="text-sm font-semibold mb-1">Editor versi baru</h2>
            <p class="text-sm text-slate-600 mb-3">
                @if ($base) Dasar: {{ $base->name }} v{{ $base->version }}. @endif
                Simpan dengan nama yang sama untuk membuat versi berikutnya. Pola memakai regex tanpa delimiter dan tidak peka huruf besar.
            </p>
            @if ($errors->any())
                <div class="mb-3 rounded-md bg-slate-100 px-4 py-3 text-sm ring-1 ring-slate-300" role="alert">
                    @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
                </div>
            @endif
            <form method="POST" action="{{ route('admin.templates.store') }}" class="space-y-3" id="template-form"
                  data-confirm="Simpan sebagai versi baru? Versi lama tetap tersimpan.">
                @csrf
                <div class="grid gap-3 md:grid-cols-3">
                    <div class="md:col-span-2">
                        <label class="label" for="t-name">Nama profil</label>
                        <input id="t-name" name="name" class="input" required maxlength="100" value="{{ old('name', $base?->name) }}">
                    </div>
                    <div class="flex flex-col justify-end gap-2 text-sm">
                        <label class="inline-flex items-center gap-2"><input type="hidden" name="is_dummy" value="0"><input type="checkbox" name="is_dummy" value="1" class="rounded border-slate-300" @checked(old('is_dummy', $base?->is_dummy ?? true))> Tandai sebagai DUMMY</label>
                        <label class="inline-flex items-center gap-2"><input type="hidden" name="activate" value="0"><input type="checkbox" name="activate" value="1" class="rounded border-slate-300" @checked(old('activate'))> Aktifkan setelah disimpan</label>
                    </div>
                </div>
                <div>
                    <label class="label" for="t-config">Konfigurasi (JSON, skema {{ \App\Services\Extraction\TemplateConfig::SCHEMA }})</label>
                    <textarea id="t-config" name="config" rows="22" class="input font-mono text-xs" spellcheck="false" required>{{ $draft }}</textarea>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button class="btn-primary">Simpan versi baru</button>
                </div>

                {{-- Pratinjau memakai isi editor tanpa menyimpan (tombol formaction, tetap berfungsi tanpa JavaScript). --}}
                <div class="border-t border-slate-200 pt-4 grid gap-3 md:grid-cols-3 items-end" id="preview-controls">
                    <div class="md:col-span-2">
                        <label class="label" for="t-sample">Pratinjau pada laporan contoh</label>
                        <select id="t-sample" name="extraction_id" class="input" @disabled(! $samples)>
                            @forelse ($samples as $id => $label)
                                <option value="{{ $id }}" @selected((int) old('extraction_id', $preview['extraction_id'] ?? 0) === $id)>{{ $label }}</option>
                            @empty
                                <option value="">Belum ada hasil ekstraksi</option>
                            @endforelse
                        </select>
                    </div>
                    <button class="btn-secondary" formaction="{{ route('admin.templates.preview') }}#preview" formnovalidate data-no-confirm @disabled(! $samples)><x-icon name="eye" class="h-4 w-4" />Pratinjau segmentasi</button>
                </div>
            </form>

        </section>

        @if ($preview)
            <section class="card" id="preview">
                <div class="px-4 py-3 border-b border-slate-200">
                    <h2 class="text-sm font-semibold">Hasil pratinjau</h2>
                    <p class="text-xs text-slate-600">{{ $preview['label'] }}. Terdeteksi {{ count($preview['findings']) }} finding (tersimpan: {{ $preview['stored_count'] }}), {{ $preview['unmatched'] }} tidak cocok template. Tidak ada data yang disimpan.</p>
                </div>
                @foreach (array_filter($preview['warnings'], fn ($w) => ! str_starts_with($w, 'Finding ')) as $w)
                    <p class="px-4 pt-2 text-sm text-amber-900">{{ $w }}</p>
                @endforeach
                <ul class="divide-y divide-slate-100">
                    @forelse ($preview['findings'] as $f)
                        <li class="px-4 py-3 text-sm">
                            <p class="font-medium break-words">{{ $f['ordinal'] }}. {{ $f['title'] ?: '(tanpa judul)' }}</p>
                            <p class="text-xs text-slate-600">CVSS {{ $f['cvss'] ?? '-' }}@if ($f['severity']) · {{ $f['severity'] }}@endif · {{ $f['images'] }} gambar
                                @unless ($f['template_match']) · <span class="text-amber-800">tidak cocok template</span>@endunless</p>
                            @foreach ($f['warnings'] as $w)<p class="text-xs text-amber-800">{{ $w }}</p>@endforeach
                        </li>
                    @empty
                        <li><x-empty-state title="Tidak ada finding yang terdeteksi dengan konfigurasi ini." icon="document" /></li>
                    @endforelse
                </ul>
            </section>
        @endif
    </div>
</x-app-layout>
