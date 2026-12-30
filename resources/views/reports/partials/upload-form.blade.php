{{--
    UploadDropzone (DESIGN 19.3, 20). Mode baru: metadata diisi. Mode revisi: metadata inti terkunci.
    Dikirim lewat XHR (upload.js) untuk progres; tetap berfungsi sebagai form biasa tanpa JavaScript.
--}}
@php
    $revision = isset($report);
    $maxMb = config('documents.max_upload_mb');
    $dups = session('duplicates');
@endphp
<form method="POST" enctype="multipart/form-data" data-upload novalidate
      action="{{ $revision ? route('reports.revisions.store', $report) : route('reports.store') }}"
      data-max-bytes="{{ $maxMb * 1048576 }}" data-extensions="{{ implode(',', config('documents.report_extensions')) }}"
      class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_19rem] items-start">
    @csrf
    <input type="hidden" name="confirm_duplicate" value="0">

    <div class="space-y-5 min-w-0">
    <section class="card p-5 sm:p-7 space-y-4">
        <h2 class="font-semibold text-ink-950">File laporan</h2>
        <div data-dropzone class="group rounded-2xl border border-dashed border-ink-900/20 bg-canvas/50 px-6 py-10 text-center transition-colors hover:border-brand-400 hover:bg-brand-50/40">
            <span class="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-white text-brand-700 ring-1 ring-ink-900/10"><x-icon name="upload" class="h-6 w-6" /></span>
            <p class="mt-4 font-semibold text-ink-900">Seret file ke sini, atau</p>
            <label for="file" class="btn-secondary mt-3 cursor-pointer">Pilih file</label>
            <input id="file" name="file" type="file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" class="sr-only" required aria-describedby="file-limits">
            <p class="mt-4 text-sm font-medium text-ink-500 break-all" data-file-name aria-live="polite">Belum ada file dipilih</p>
        </div>
        <ul id="file-limits" class="flex flex-wrap gap-2 text-xs text-ink-600">
            <li class="rounded-lg bg-canvas px-2.5 py-1">Format: PDF, DOC, atau DOCX. Isi file diperiksa, bukan hanya ekstensinya.</li>
            <li class="rounded-lg bg-canvas px-2.5 py-1">Ukuran maksimal {{ $maxMb }} MB, maksimal {{ config('documents.max_pages') }} halaman.</li>
            <li class="rounded-lg bg-canvas px-2.5 py-1">Dokumen terproteksi kata sandi tidak dapat diproses.</li>
        </ul>
        <p class="text-sm text-red-700" data-field-error="file">{{ $errors->first('file') }}</p>

        <div data-duplicate class="rounded-2xl bg-amber-50 px-4 py-3.5 text-sm text-amber-900 space-y-2" role="alert" @unless($dups) hidden @endunless>
            <p class="font-semibold">File yang sama sudah pernah diunggah.</p>
            <p class="text-xs">SHA-256: <span class="font-mono break-all" data-duplicate-hash>{{ $dups['sha256'] ?? '' }}</span></p>
            <ul class="list-disc pl-5" data-duplicate-list>
                @foreach ($dups['own'] ?? [] as $d)
                    <li><a class="link" href="{{ $d['url'] }}">{{ $d['project'] }} (revisi {{ $d['revision_no'] }}, {{ $d['uploaded_at'] }})</a></li>
                @endforeach
            </ul>
            <p data-duplicate-others @if (empty($dups['others'])) hidden @endif>File yang sama juga ada di <span data-duplicate-others-count>{{ $dups['others'] ?? 0 }}</span> laporan pengguna lain.</p>
            <p>Anda tetap dapat melanjutkan jika memang diperlukan.</p>
            {{-- Tanpa JavaScript: centang lalu kirim ulang. Dengan JavaScript: tombol di bawah. --}}
            <label class="flex items-center gap-2" data-noscript><input type="checkbox" name="confirm_duplicate" value="1"> Saya tetap ingin mengunggah file ini</label>
            <button type="button" class="btn-secondary btn-sm" data-duplicate-confirm hidden>Tetap unggah</button>
        </div>
    </section>

    <section class="card p-5 sm:p-7 space-y-4">
        <h2 class="font-semibold text-ink-950">Metadata laporan</h2>
        @if ($revision)
            <dl class="grid gap-3 sm:grid-cols-3 text-sm">
                <div><dt class="label">Nama proyek</dt><dd class="text-ink-900">{{ $report->project_name }}</dd></div>
                <div><dt class="label">Kode proyek</dt><dd class="text-ink-900">{{ $report->project_code }}</dd></div>
                <div><dt class="label">Revisi baru</dt><dd class="text-ink-900 tabular-nums">{{ $report->latest_revision_no + 1 }}</dd></div>
            </dl>
            <p class="text-xs text-ink-600">Metadata inti terkunci dan mengikuti laporan asal.</p>
        @else
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="project_name">Nama proyek <span class="text-red-700">*</span></label>
                    <input id="project_name" name="project_name" value="{{ old('project_name') }}" class="input" required maxlength="255">
                    <p class="mt-1 text-sm text-red-700" data-field-error="project_name">{{ $errors->first('project_name') }}</p>
                </div>
                <div>
                    <label class="label" for="project_code">Kode proyek <span class="text-red-700">*</span></label>
                    <input id="project_code" name="project_code" value="{{ old('project_code') }}" class="input" required maxlength="64" aria-describedby="project_code_help">
                    <p id="project_code_help" class="mt-1 text-xs text-ink-600">Dipakai sebagai pengganti nama klien. Huruf, angka, spasi, titik, garis bawah, garis miring, atau tanda hubung.</p>
                    <p class="mt-1 text-sm text-red-700" data-field-error="project_code">{{ $errors->first('project_code') }}</p>
                </div>
            </div>
        @endif
        <div>
            <label class="label" for="notes">{{ $revision ? 'Catatan revisi' : 'Catatan singkat' }} <span class="text-ink-500 font-normal">(opsional)</span></label>
            <textarea id="notes" name="notes" rows="3" maxlength="2000" class="input">{{ old('notes') }}</textarea>
            <p class="mt-1 text-sm text-red-700" data-field-error="notes">{{ $errors->first('notes') }}</p>
        </div>
    </section>

    <div class="rounded-2xl bg-ink-100 px-4 py-3 text-sm text-ink-900" data-upload-error role="alert" hidden></div>

    <div data-progress hidden role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="Progres unggah">
        <div class="h-2.5 w-full rounded-full bg-white overflow-hidden"><div class="h-2.5 rounded-full bg-brand-600 transition-all" style="width:0%" data-progress-fill></div></div>
        <p class="mt-1.5 text-sm text-ink-700" data-progress-text aria-live="polite">Mengunggah 0%</p>
    </div>

    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
        <a href="{{ $revision ? route('reports.show', $report) : route('reports.index') }}" class="btn-secondary justify-center">Batal</a>
        <button type="submit" class="btn-primary justify-center"><x-icon name="upload" class="h-4 w-4" />{{ $revision ? 'Unggah revisi' : 'Unggah laporan' }}</button>
    </div>
    </div>

    {{-- Alur setelah unggah (DESIGN 11): urutan nyata pemrosesan laporan --}}
    <aside class="card p-6 lg:sticky lg:top-20">
        <h2 class="font-semibold text-ink-950">Setelah diunggah</h2>
        <ol class="mt-4 space-y-4">
            @foreach ([
                ['Pemeriksaan file', 'Format, ukuran, dan jumlah halaman diperiksa.'],
                ['Pembacaan finding', 'Setiap finding dan gambar bukti dibaca dari dokumen.'],
                ['Validasi', 'Sistem dan AI memeriksa tiap finding terhadap aturan dan referensi.'],
                ['Hasil', \App\Support\Ui::review() ? 'Laporan dikembalikan dengan catatan perbaikan, atau diteruskan ke reviewer.' : 'Ada perbaikan besar: laporan dikembalikan dengan catatan perbaikan. Selain itu: lolos pemeriksaan.'],
            ] as $i => [$step, $desc])
                <li class="flex gap-3">
                    <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-canvas text-xs font-semibold text-ink-700 ring-1 ring-ink-900/10">{{ $i + 1 }}</span>
                    <div><p class="text-sm font-semibold text-ink-900">{{ $step }}</p><p class="mt-0.5 text-xs leading-relaxed text-ink-600">{{ $desc }}</p></div>
                </li>
            @endforeach
        </ol>
        <p class="mt-5 text-xs text-ink-500">Status diperbarui otomatis di halaman laporan.</p>
    </aside>
</form>
