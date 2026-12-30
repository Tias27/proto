<x-app-layout :title="$document->title">
    {{-- DESIGN 19.10: detail dokumen, riwayat versi, dan pratinjau chunk --}}
    <x-page-header :title="$document->title" :subtitle="$document->categoryLabel().' · berlaku '.$document->effective_date->format('d M Y').' · dibuat oleh '.($document->creator?->name ?? '-')">
        <a href="{{ route('admin.kb.index') }}" class="btn-secondary">Kembali</a>
        <button type="button" class="btn-primary" data-dialog-open="#dlg-new-version"><x-icon name="upload" class="h-4 w-4" />Unggah versi baru</button>
        @if ($document->is_active)
            <form method="POST" action="{{ route('admin.kb.documents.deactivate', $document) }}"
                  data-confirm="Nonaktifkan dokumen ini? Chunk-nya tidak dipakai pada validasi berikutnya. Versi dan riwayat tetap tersimpan.">
                @csrf
                <button class="btn-secondary">Nonaktifkan</button>
            </form>
        @endif
    </x-page-header>

    <div class="space-y-4" @if ($processing) data-refresh-seconds="10" @endif>
        @if ($document->is_dummy)
            <x-warning-banner title="Dokumen DUMMY">Isi dokumen ini adalah contoh untuk pengujian, bukan standar perusahaan.</x-warning-banner>
        @endif
        @unless ($document->is_active)
            <x-warning-banner type="info" title="Dokumen nonaktif">Chunk dokumen ini tidak dipakai pada validasi baru. Unggah versi baru untuk mengaktifkannya kembali.</x-warning-banner>
        @endunless
        @if ($processing)
            <p class="text-sm text-ink-600" role="status"><x-icon name="spinner" class="inline h-4 w-4 animate-spin" /> Versi baru sedang diproses. Halaman ini diperbarui otomatis.</p>
        @endif

        <section class="card">
            <h2 class="px-5 pt-5 pb-3 text-base font-extrabold">Riwayat versi</h2>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr>
                        <th scope="col">Versi</th><th scope="col">Status</th><th scope="col">File</th><th scope="col">Chunk</th>
                        <th scope="col">Embedding</th><th scope="col">Diunggah</th><th scope="col"><span class="sr-only">Aksi</span></th>
                    </tr></thead>
                    <tbody class="divide-y divide-ink-100 bg-white">
                    @foreach ($versions as $v)
                        <tr @class(['bg-ink-50' => $selected?->id === $v->id])>
                            <td class="tabular-nums font-medium">v{{ $v->version_no }}</td>
                            <td>
                                <span @class(['font-medium', 'text-emerald-800' => $v->status === 'active', 'text-amber-800' => $v->status === 'failed', 'text-ink-600' => ! in_array($v->status, ['active', 'failed'], true)])>{{ $v->statusLabel() }}</span>
                                @if ($v->error_message)<span class="block text-xs text-amber-800">{{ $v->error_message }}</span>@endif
                            </td>
                            <td class="break-all text-xs">{{ $v->original_name }}<span class="block text-ink-500">{{ \App\Support\Display::bytes($v->size) }} · SHA-256 {{ substr($v->sha256, 0, 12) }}…</span></td>
                            <td class="tabular-nums">{{ $v->chunk_count }}</td>
                            <td>
                                <span @class(['text-amber-800 font-medium' => in_array($v->embedding_status, ['partial', 'failed'], true)])>{{ $v->embeddingLabel() }}</span>
                                @if (in_array($v->embedding_status, ['complete', 'partial', 'failed'], true))
                                    <span class="block text-xs text-ink-500">{{ $v->embedded_count }}/{{ $v->chunk_count }} · {{ $v->embedding_model }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">@dt($v->created_at)<span class="block text-xs text-ink-500">{{ $v->uploader?->name ?? '-' }}</span></td>
                            <td class="text-right">
                                @if ($v->chunk_count > 0)
                                    <a href="{{ route('admin.kb.documents.show', [$document, 'version' => $v->id]) }}#chunks" class="btn-secondary btn-sm">Lihat chunk</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @if ($selected)
            <section class="card" id="chunks">
                <div class="px-4 py-3 border-b border-ink-200">
                    <h2 class="text-base font-extrabold">Chunk versi {{ $selected->version_no }}</h2>
                    <p class="text-xs text-ink-600">{{ $selected->chunk_count }} chunk, dipecah per heading (maksimal {{ config('ai.rag.chunk_size') }} karakter, overlap {{ config('ai.rag.chunk_overlap') }}).</p>
                </div>
                @if ($chunks->isEmpty())
                    <x-empty-state title="Versi ini belum memiliki chunk." :description="$selected->status === 'processing' ? 'Pemrosesan belum selesai.' : null" icon="document" />
                @else
                    <ul class="divide-y divide-ink-100">
                        @foreach ($chunks as $c)
                            <li class="px-4 py-3 text-sm">
                                <p class="text-xs text-ink-600">
                                    #{{ $c->ordinal }} · {{ $c->heading_path ?: '(tanpa heading)' }}@if ($c->page) · halaman {{ $c->page }}@endif
                                    · {{ $c->char_count }} karakter
                                    @if ($c->embedding_status === 'failed') · <span class="text-amber-800 font-medium">embedding gagal</span>@endif
                                </p>
                                <details class="mt-1">
                                    <summary class="cursor-pointer break-words">{{ \Illuminate\Support\Str::limit($c->body, 220) }}</summary>
                                    <pre class="mt-2 whitespace-pre-wrap break-words rounded bg-ink-50 p-3 text-xs font-sans">{{ $c->body }}</pre>
                                </details>
                            </li>
                        @endforeach
                    </ul>
                    @if ($chunks->hasPages())<div class="px-5 py-3 border-t border-ink-100">{{ $chunks->fragment('chunks')->links() }}</div>@endif
                @endif
            </section>
        @endif
    </div>

    @push('dialogs')
        <dialog id="dlg-new-version" class="modal" @if ($errors->newVersion->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('admin.kb.versions.store', $document) }}" enctype="multipart/form-data" class="p-6 space-y-4">
                @csrf
                <h2 class="text-base font-extrabold">Unggah versi baru</h2>
                {{-- FR-KB-04: keterangan wajib di dialog unggah (DESIGN 19.10) --}}
                <p class="text-sm text-ink-600">Versi baru dipakai untuk validasi berikutnya setelah selesai diproses. Hasil validasi yang sudah selesai tetap menunjuk versi lama dan tidak berubah. Versi lama tetap tersimpan.</p>
                <div><label class="label" for="v-file">File (PDF, DOCX, atau TXT)</label><input id="v-file" name="file" type="file" class="input" accept=".pdf,.docx,.txt" required>
                    <x-input-error :messages="$errors->newVersion->get('file')" /></div>
                <div><label class="label" for="v-date">Tanggal berlaku baru (opsional)</label><input id="v-date" name="effective_date" type="date" class="input" value="{{ old('effective_date') }}">
                    <x-input-error :messages="$errors->newVersion->get('effective_date')" /></div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="btn-secondary" data-dialog-close>Batal</button>
                    <button type="submit" class="btn-primary">Unggah versi</button>
                </div>
            </form>
        </dialog>
    @endpush
</x-app-layout>
