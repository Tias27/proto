<x-app-layout :title="'Revisi '.$revision->revision_no.' · '.$report->project_name">
    {{-- Hasil satu revisi (DESIGN 19.4, FR-PTR-02, FR-PTR-03, FR-PTR-04) --}}
    @php
        $file = $revision->file;
        $isCurrent = $revision->id === $report->current_revision_id;
        $classOf = fn ($f) => $result?->classifications[$f->id] ?? null;
        $extractionWarnings = array_values(array_filter((array) ($revision->extraction?->warnings ?? []), fn ($w) => ($w['code'] ?? '') !== 'FR-EXT-07'));
    @endphp

    <a href="{{ route('reports.show', $report) }}" class="mb-3 inline-flex items-center gap-1.5 text-sm font-semibold text-ink-500 hover:text-brand-700">
        <x-icon name="arrow-uturn" class="h-4 w-4" />{{ $report->project_name }}
    </a>
    <x-page-header :title="'Hasil revisi '.$revision->revision_no" :subtitle="'Diunggah '.\App\Support\Display::datetime($revision->created_at).' oleh '.($revision->uploader?->name ?? '-')">
        @if ($isCurrent)<x-status-badge :report="$report" />@endif
        @if ($file && ! $file->purged_at)
            <a href="{{ route('revisions.files.original', $revision) }}" class="btn-secondary"><x-icon name="download" class="h-4 w-4" />Unduh file asli</a>
        @endif
    </x-page-header>

    <div class="space-y-5">
        @if ($revision->processing_stage === 'waiting_ai')
            {{-- ERR-05: antre ulang otomatis --}}
            <x-warning-banner type="info" title="Menunggu layanan AI">{{ $revision->failure_message }}</x-warning-banner>
        @endif
        @if ($revision->processing_status === 'failed')
            <x-warning-banner title="Revisi gagal diproses">{{ $revision->failure_message ?: 'Terjadi kesalahan. Silakan coba beberapa saat lagi.' }}</x-warning-banner>
        @endif
        @if ($revision->extraction?->unmatched_count || $extractionWarnings)
            {{-- FR-EXT-07, DOC-12: laporan tidak dianggap lengkap tanpa peringatan --}}
            <x-warning-banner title="Perhatikan hasil pembacaan dokumen">
                <ul class="list-disc pl-4 space-y-0.5">
                    @if ($revision->extraction?->unmatched_count)
                        <li>{{ $revision->extraction->unmatched_count }} dari {{ $revision->extraction->finding_count }} finding tidak cocok dengan template karena ada field wajib yang tidak terbaca.</li>
                    @endif
                    @foreach ($extractionWarnings as $w)<li>{{ is_array($w) ? ($w['message'] ?? '') : $w }}</li>@endforeach
                </ul>
            </x-warning-banner>
        @endif

        <div class="grid gap-3 grid-cols-2 lg:grid-cols-5">
            <x-stat-card label="Finding" :value="$summary->total ?? ($revision->extraction?->finding_count ?? 0)" icon="list" />
            <x-stat-card label="MAJOR ISSUES" :value="(int) ($summary->major ?? 0)" icon="x-mark" tone="red" />
            <x-stat-card label="MINOR ISSUES" :value="(int) ($summary->minor ?? 0)" icon="warning" tone="amber" />
            <x-stat-card label="PASS" :value="(int) ($summary->pass ?? 0)" icon="check" tone="emerald" />
            <x-stat-card label="Perlu review manusia" :value="(int) ($summary->flagged ?? 0)" icon="eye" tone="sky" class="col-span-2 lg:col-span-1" />
        </div>

        @if ($revision->findings->isEmpty())
            <section class="card">
                @if (in_array($revision->processing_status, ['queued', 'extracting', 'validating'], true))
                    <x-empty-state title="Revisi sedang diproses." description="Daftar finding tampil setelah ekstraksi selesai." icon="spinner" />
                @else
                    <x-empty-state title="Tidak ada finding yang terbaca dari revisi ini." icon="document" />
                @endif
            </section>
        @else
            <div class="grid gap-5 grid-cols-1 xl:grid-cols-[15rem_minmax(0,1fr)] items-start">
                {{-- FindingList: outline yang tetap terlihat saat menggulir --}}
                <nav class="card-tint min-w-0 p-3 xl:sticky xl:top-20" aria-label="Daftar finding">
                    <p class="px-2 pb-2 pt-1 text-sm font-extrabold">Finding</p>
                    <ol class="space-y-0.5">
                        @foreach ($revision->findings as $f)
                            @php $c = $classOf($f); @endphp
                            <li>
                                <a href="#finding-{{ $f->id }}" class="flex items-center gap-2.5 rounded-xl px-2 py-2 text-sm hover:bg-white">
                                    <span @class(['h-2.5 w-2.5 shrink-0 rounded-full',
                                        'bg-red-500' => $c?->class?->value === 'MAJOR', 'bg-amber-400' => $c?->class?->value === 'MINOR',
                                        'bg-emerald-500' => $c?->class?->value === 'PASS', 'bg-ink-300' => ! $c])></span>
                                    <span class="min-w-0 flex-1 truncate font-semibold text-ink-800">{{ $f->ordinal }}. {{ $f->title ?: '(tanpa judul)' }}</span>
                                    @if ($c?->needs_human_review)<x-icon name="eye" class="h-4 w-4 shrink-0 text-sky-700" /><span class="sr-only">perlu review manusia</span>@endif
                                    @if ($c)<span class="sr-only">{{ $c->class->label() }}</span>@endif
                                </a>
                            </li>
                        @endforeach
                    </ol>
                    <p class="mt-3 border-t border-brand-100 px-2 pt-3 text-xs text-ink-600">AI hanya memberi usulan. Keputusan akhir ada pada reviewer.</p>
                </nav>

                <div class="space-y-5 min-w-0">
                    @foreach ($revision->findings as $f)
                        @include('reports.revisions.partials.finding-result', ['f' => $f])
                    @endforeach
                </div>
            </div>
        @endif

        @if ($revision->images->isNotEmpty())
            <section class="card p-5">
                <h2 class="text-base font-extrabold">Semua gambar bukti ({{ $revision->images->count() }})</h2>
                @if ($revision->images->contains(fn ($i) => $i->sensor_status !== 'pending'))
                    {{-- FR-SAN-02, SEC-09: batasan sensor gambar dijelaskan kepada pengguna --}}
                    <p class="mt-1 text-sm text-ink-600 max-w-3xl">Sebelum dikirim ke AI, data sensitif (IP, hostname, email, token, kata sandi, kunci) diganti token pada teks dan ditutup pada gambar.
                        Penutupan gambar memakai posisi teks hasil OCR, jadi tidak menjamin seluruh data sensitif tertutup.</p>
                @endif
                @php $ordinals = $revision->findings->pluck('ordinal', 'id'); @endphp
                <ul class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($revision->images as $img)
                        <li class="overflow-hidden rounded-2xl bg-ink-50">
                            <button type="button" class="block w-full bg-white" data-zoom-src="{{ route('revisions.images.show', [$revision, $img, 'original']) }}" data-caption="Gambar {{ $img->image_ref }}">
                                <img src="{{ route('revisions.images.show', [$revision, $img, 'original']) }}" alt="Gambar bukti {{ $img->image_ref }}" loading="lazy" class="h-40 w-full object-contain">
                            </button>
                            <div class="p-3 text-xs text-ink-600 space-y-1">
                                <p class="font-bold text-ink-800">@if ($img->finding_id)<a href="#finding-{{ $img->finding_id }}" class="hover:text-brand-700">Finding {{ $ordinals[$img->finding_id] ?? '' }}</a>@else<span class="text-amber-800">Tidak terhubung ke finding</span>@endif</p>
                                <p>{{ $img->width }}×{{ $img->height }} px @if ($img->page), halaman {{ $img->page }}@endif
                                    @if ($img->link_confidence), keterkaitan {{ ['high' => 'tinggi', 'medium' => 'sedang', 'low' => 'rendah'][$img->link_confidence] ?? $img->link_confidence }}@endif
                                    @if ($img->ocr_confidence !== null), OCR {{ round($img->ocr_confidence) }}%@endif</p>
                                <p @class(['text-amber-800 font-semibold' => $img->sensor_status === 'skipped'])>
                                    {{ $img->sensorLabel() }}@if ($img->sensor_status === 'redacted') ({{ $img->redacted_boxes }} area)@endif.
                                    @if ($img->sensor_note){{ ucfirst($img->sensor_note) }}.@endif
                                    @if ($img->sanitized_storage_key)
                                        <a href="{{ route('revisions.images.show', [$revision, $img, 'sanitized']) }}" target="_blank" rel="noopener" class="link">Lihat versi sensor</a>
                                    @endif
                                </p>
                                @if ($img->sensor_status === 'skipped' && $img->finding_id)
                                    <p class="text-sky-800"><x-icon name="eye" class="inline h-3.5 w-3.5" /> Finding terkait perlu review manusia.</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="grid gap-5 lg:grid-cols-2 items-start">
            <section class="card p-5">
                <h2 class="text-base font-extrabold mb-3">File revisi</h2>
                @if ($file)
                    <dl class="grid gap-3 sm:grid-cols-2 text-sm">
                        <div class="sm:col-span-2"><dt>File</dt><dd class="break-all">{{ $file->original_name }}</dd></div>
                        <div><dt>Format dan ukuran</dt><dd>{{ strtoupper($file->kind) }}, {{ \App\Support\Display::bytes($file->size) }}@if ($file->page_count), {{ $file->page_count }} halaman @endif</dd></div>
                        <div><dt>Pemrosesan</dt><dd>{{ $revision->processingLabel() }}</dd></div>
                        <div class="sm:col-span-2"><dt>SHA-256</dt><dd class="font-mono text-xs break-all select-all">{{ $file->sha256 }}</dd></div>
                        @if ($revision->notes)
                            <div class="sm:col-span-2"><dt>Catatan revisi</dt><dd class="whitespace-pre-line break-words">{{ $revision->notes }}</dd></div>
                        @endif
                    </dl>
                @endif
            </section>

            @if ($result)
                @php $run = $result->run; @endphp
                <section class="card p-5">
                    {{-- FR-VAL-08, BR-15: konfigurasi yang dipakai run ini --}}
                    <h2 class="text-base font-extrabold mb-3">Proses validasi</h2>
                    <dl class="grid gap-3 sm:grid-cols-2 text-sm">
                        <div><dt>Selesai</dt><dd>{{ \App\Support\Display::datetime($run->finished_at) }}</dd></div>
                        <div><dt>Versi aturan dan prompt</dt><dd>Aturan v{{ $run->rule_version }} · {{ $run->prompt_version }}</dd></div>
                        <div><dt>Pencarian referensi</dt><dd>{{ $result->retrievalLabel() }}</dd></div>
                        <div><dt>Penilaian gambar</dt><dd>{{ $run->vision_used ? 'Gambar tersensor dibaca langsung oleh AI' : 'Lewat teks OCR, bukti gambar yang dinilai mendukung tetap ditinjau manusia' }}</dd></div>
                        <div class="sm:col-span-2"><dt>Knowledge base</dt>
                            <dd>@foreach ((array) $run->kb_version_set as $kb){{ $kb['title'] }} v{{ $kb['version_no'] }}{{ $loop->last ? '' : ', ' }}@endforeach</dd></div>
                        @unless (request()->user()->isPentester())
                            <div><dt>Model AI</dt><dd class="break-all">{{ $run->model }}@if ($run->embedding_model), embedding {{ $run->embedding_model }}@endif</dd></div>
                            <div><dt>Pemakaian</dt><dd>{{ $run->ai_calls }} panggilan AI, {{ $run->ai_retries }} ulang{{ $run->tokens_total !== null ? ", ".number_format($run->tokens_total, 0, ",", ".")." token" : "" }}</dd></div>
                        @endunless
                    </dl>
                    @if ($run->warnings)
                        <details class="mt-4 text-sm">
                            <summary class="cursor-pointer font-semibold text-ink-700">Catatan proses ({{ count($run->warnings) }})</summary>
                            <ul class="mt-2 list-disc pl-5 text-xs text-ink-600 space-y-0.5">
                                @foreach ($run->warnings as $w)<li>{{ $w }}</li>@endforeach
                            </ul>
                        </details>
                    @endif
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
