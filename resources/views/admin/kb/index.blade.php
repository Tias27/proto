<x-app-layout title="Knowledge Base">
    {{-- DESIGN 19.10, FR-KB-01 s.d. FR-KB-05 --}}
    <x-page-header title="Knowledge Base" subtitle="Dokumen standar yang dipakai sebagai referensi validasi AI. Hanya versi aktif yang dipakai pada validasi berikutnya.">
        <button type="button" class="btn-primary" data-dialog-open="#dlg-create-doc"><x-icon name="upload" class="h-4 w-4" />Unggah dokumen</button>
    </x-page-header>

    <div class="space-y-4" @if ($processing) data-refresh-seconds="10" @endif>
        @if (! $activeSet)
            {{-- ERR-07 --}}
            <x-warning-banner title="Knowledge base belum aktif.">
                Validasi laporan tidak dapat dijalankan sampai minimal satu dokumen memiliki versi aktif.
            </x-warning-banner>
        @endif
        @if (! $embeddingModel)
            <x-warning-banner type="info" title="Embedding tidak tersedia">
                Model embedding belum dikonfigurasi atau belum terbukti oleh <code>ai:probe</code>. Referensi diambil dengan pencarian kata kunci (FULLTEXT).
            </x-warning-banner>
        @elseif (! $https)
            <x-warning-banner title="Endpoint embedding bukan HTTPS">
                Hanya dokumen berlabel DUMMY yang dikirim ke layanan embedding. Dokumen lain dicari dengan FULLTEXT.
            </x-warning-banner>
        @endif
        @if ($processing)
            <p class="text-sm text-slate-600" role="status"><x-icon name="spinner" class="inline h-4 w-4 animate-spin" /> Ada dokumen yang sedang diproses. Halaman ini diperbarui otomatis.</p>
        @endif

        <section class="card">
            <h2 class="px-4 py-3 border-b border-slate-200 text-sm font-semibold">Dokumen ({{ count($activeSet) }} aktif dari {{ $documents->count() }})</h2>
            @if ($documents->isEmpty())
                <x-empty-state title="Belum ada dokumen standar." description="Unggah dokumen PDF, DOCX, atau TXT untuk mengaktifkan knowledge base." icon="book" />
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr>
                            <th scope="col">Dokumen</th><th scope="col">Kategori</th><th scope="col">Berlaku</th><th scope="col">Versi aktif</th>
                            <th scope="col">Chunk</th><th scope="col">Embedding</th><th scope="col">Versi terbaru</th><th scope="col"><span class="sr-only">Aksi</span></th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($documents as $d)
                            @php $active = $d->activeVersion; $latest = $d->latestVersion; @endphp
                            <tr>
                                <td class="font-medium break-words">
                                    <a href="{{ route('admin.kb.documents.show', $d) }}" class="hover:underline">{{ $d->title }}</a>
                                    @if ($d->is_dummy)<span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-900">DUMMY</span>@endif
                                    @unless ($d->is_active)<span class="ml-1 rounded bg-slate-200 px-1.5 py-0.5 text-xs font-semibold text-slate-700">NONAKTIF</span>@endunless
                                </td>
                                <td>{{ $d->categoryLabel() }}</td>
                                <td class="whitespace-nowrap">{{ $d->effective_date->format('d M Y') }}</td>
                                <td class="tabular-nums">{{ $active ? 'v'.$active->version_no : '-' }}</td>
                                <td class="tabular-nums">{{ $active?->chunk_count ?? '-' }}</td>
                                <td>
                                    @if ($active)
                                        <span @class(['text-amber-800 font-medium' => in_array($active->embedding_status, ['partial', 'failed'], true)])>{{ $active->embeddingLabel() }}</span>
                                        @if ($active->embedding_status === 'partial')<span class="block text-xs text-amber-800">{{ $active->embedded_count }}/{{ $active->chunk_count }} chunk</span>@endif
                                    @else - @endif
                                </td>
                                <td class="whitespace-nowrap">
                                    @if ($latest && $latest->id !== $active?->id)
                                        v{{ $latest->version_no }} · <span @class(['text-amber-800' => $latest->status === 'failed'])>{{ $latest->statusLabel() }}</span>
                                    @else - @endif
                                </td>
                                <td class="text-right"><a href="{{ route('admin.kb.documents.show', $d) }}" class="btn-secondary btn-sm">Detail</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    @push('dialogs')
        <dialog id="dlg-create-doc" class="modal" @if ($errors->createDocument->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('admin.kb.documents.store') }}" enctype="multipart/form-data" class="p-6 space-y-4">
                @csrf
                <h2 class="text-base font-semibold">Unggah dokumen standar</h2>
                <p class="text-sm text-slate-600">PDF, DOCX, atau TXT, maksimal {{ config('documents.max_upload_mb') }} MB. Dokumen diproses di background lalu langsung aktif. Hasil validasi yang sudah selesai tidak berubah.</p>
                <div><label class="label" for="kb-title">Judul</label><input id="kb-title" name="title" class="input" maxlength="255" value="{{ old('title') }}" required>
                    <x-input-error :messages="$errors->createDocument->get('title')" /></div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="kb-category">Kategori</label>
                        <select id="kb-category" name="category" class="input" required>
                            @foreach ($categories as $value => $label)<option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>@endforeach
                        </select><x-input-error :messages="$errors->createDocument->get('category')" /></div>
                    <div><label class="label" for="kb-date">Tanggal berlaku</label><input id="kb-date" name="effective_date" type="date" class="input" value="{{ old('effective_date', now()->toDateString()) }}" required>
                        <x-input-error :messages="$errors->createDocument->get('effective_date')" /></div>
                </div>
                <div><label class="label" for="kb-file">File</label><input id="kb-file" name="file" type="file" class="input" accept=".pdf,.docx,.txt" required>
                    <x-input-error :messages="$errors->createDocument->get('file')" /></div>
                <label class="inline-flex items-center gap-2 text-sm"><input type="hidden" name="is_dummy" value="0"><input type="checkbox" name="is_dummy" value="1" class="rounded border-slate-300" @checked(old('is_dummy'))> Tandai sebagai DUMMY (bukan standar perusahaan)</label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="btn-secondary" data-dialog-close>Batal</button>
                    <button type="submit" class="btn-primary">Unggah</button>
                </div>
            </form>
        </dialog>
    @endpush
</x-app-layout>
