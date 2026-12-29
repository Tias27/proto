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
      class="space-y-6">
    @csrf
    <input type="hidden" name="confirm_duplicate" value="0">

    <section class="card p-4 sm:p-6 space-y-4">
        <h2 class="text-sm font-semibold text-slate-900">File laporan</h2>
        <div data-dropzone class="rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center">
            <x-icon name="upload" class="mx-auto h-8 w-8 text-slate-400" />
            <p class="mt-2 text-sm text-slate-700">Seret file ke sini, atau</p>
            <label for="file" class="btn-secondary mt-3 cursor-pointer">Pilih file</label>
            <input id="file" name="file" type="file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" class="sr-only" required aria-describedby="file-limits">
            <p class="mt-3 text-sm font-medium text-slate-900 break-all" data-file-name aria-live="polite">Belum ada file dipilih</p>
        </div>
        <ul id="file-limits" class="text-xs text-slate-600 list-disc pl-5 space-y-0.5">
            <li>Format: PDF, DOC, atau DOCX. Isi file diperiksa, bukan hanya ekstensinya.</li>
            <li>Ukuran maksimal {{ $maxMb }} MB, maksimal {{ config('documents.max_pages') }} halaman.</li>
            <li>Dokumen terproteksi kata sandi tidak dapat diproses.</li>
        </ul>
        <p class="text-sm text-red-700" data-field-error="file">{{ $errors->first('file') }}</p>

        <div data-duplicate class="rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200 space-y-2" role="alert" @unless($dups) hidden @endunless>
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

    <section class="card p-4 sm:p-6 space-y-4">
        <h2 class="text-sm font-semibold text-slate-900">Metadata laporan</h2>
        @if ($revision)
            <dl class="grid gap-3 sm:grid-cols-3 text-sm">
                <div><dt class="label">Nama proyek</dt><dd class="text-slate-900">{{ $report->project_name }}</dd></div>
                <div><dt class="label">Kode proyek</dt><dd class="text-slate-900">{{ $report->project_code }}</dd></div>
                <div><dt class="label">Revisi baru</dt><dd class="text-slate-900 tabular-nums">{{ $report->latest_revision_no + 1 }}</dd></div>
            </dl>
            <p class="text-xs text-slate-600">Metadata inti terkunci dan mengikuti laporan asal.</p>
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
                    <p id="project_code_help" class="mt-1 text-xs text-slate-600">Dipakai sebagai pengganti nama klien. Huruf, angka, spasi, titik, garis bawah, garis miring, atau tanda hubung.</p>
                    <p class="mt-1 text-sm text-red-700" data-field-error="project_code">{{ $errors->first('project_code') }}</p>
                </div>
            </div>
        @endif
        <div>
            <label class="label" for="notes">{{ $revision ? 'Catatan revisi' : 'Catatan singkat' }} <span class="text-slate-500 font-normal">(opsional)</span></label>
            <textarea id="notes" name="notes" rows="3" maxlength="2000" class="input">{{ old('notes') }}</textarea>
            <p class="mt-1 text-sm text-red-700" data-field-error="notes">{{ $errors->first('notes') }}</p>
        </div>
    </section>

    <div class="rounded-md bg-slate-100 px-4 py-3 text-sm text-slate-900 ring-1 ring-slate-300" data-upload-error role="alert" hidden></div>

    <div data-progress hidden role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="Progres unggah">
        <div class="h-2 w-full rounded bg-slate-200 overflow-hidden"><div class="h-2 bg-indigo-600 transition-all" style="width:0%" data-progress-fill></div></div>
        <p class="mt-1 text-sm text-slate-700" data-progress-text aria-live="polite">Mengunggah 0%</p>
    </div>

    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
        <a href="{{ $revision ? route('reports.show', $report) : route('reports.index') }}" class="btn-secondary justify-center">Batal</a>
        <button type="submit" class="btn-primary justify-center"><x-icon name="upload" class="h-4 w-4" />{{ $revision ? 'Unggah revisi' : 'Unggah laporan' }}</button>
    </div>
</form>
