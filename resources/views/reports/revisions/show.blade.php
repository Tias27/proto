<x-app-layout :title="'Revisi '.$revision->revision_no.' · '.$report->project_name">
    {{-- Hasil satu revisi (DESIGN 19.4, FR-PTR-02, FR-PTR-04) --}}
    @php $file = $revision->file; $isCurrent = $revision->id === $report->current_revision_id; @endphp

    <nav class="mb-2 text-sm"><a href="{{ route('reports.show', $report) }}" class="link">&larr; {{ $report->project_name }}</a></nav>
    <x-page-header :title="'Revisi '.$revision->revision_no" :subtitle="$report->project_code.' · diunggah '.\App\Support\Display::datetime($revision->created_at).' oleh '.($revision->uploader?->name ?? '-')">
        @if ($isCurrent)<x-status-badge :report="$report" class="self-center" />@endif
        @if ($file && ! $file->purged_at)
            <a href="{{ route('revisions.files.original', $revision) }}" class="btn-secondary"><x-icon name="download" class="h-4 w-4" />Unduh file asli</a>
        @endif
    </x-page-header>

    <div class="space-y-4">
        <x-warning-banner type="info">AI hanya memberi usulan. Keputusan akhir ada pada reviewer.</x-warning-banner>

        @if ($revision->processing_stage === 'waiting_ai')
            {{-- ERR-05: antre ulang otomatis --}}
            <x-warning-banner type="info" title="Menunggu layanan AI">{{ $revision->failure_message }}</x-warning-banner>
        @endif
        @if ($revision->processing_status === 'failed')
            <x-warning-banner title="Revisi gagal diproses">{{ $revision->failure_message ?: 'Terjadi kesalahan. Silakan coba beberapa saat lagi.' }}</x-warning-banner>
        @endif
        @if ($revision->extraction?->unmatched_count)
            {{-- FR-EXT-07: laporan tidak dianggap lengkap tanpa peringatan --}}
            <x-warning-banner title="Sebagian finding tidak cocok dengan template">
                {{ $revision->extraction->unmatched_count }} dari {{ $revision->extraction->finding_count }} finding memiliki field wajib yang tidak terbaca. Periksa finding bertanda di bawah.
            </x-warning-banner>
        @endif
        @php $extractionWarnings = array_filter((array) ($revision->extraction?->warnings ?? []), fn ($w) => ($w['code'] ?? '') !== 'FR-EXT-07'); @endphp
        @if ($extractionWarnings)
            <x-warning-banner title="Peringatan ekstraksi">
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach ($extractionWarnings as $w)<li>{{ is_array($w) ? ($w['message'] ?? '') : $w }}</li>@endforeach
                </ul>
            </x-warning-banner>
        @endif

        <div class="grid gap-3 grid-cols-2 lg:grid-cols-5">
            <x-stat-card label="Total finding" :value="$summary->total ?? ($revision->extraction?->finding_count ?? 0)" icon="list" />
            <x-stat-card label="PASS" :value="(int) ($summary->pass ?? 0)" icon="check" tone="emerald" />
            <x-stat-card label="MINOR ISSUES" :value="(int) ($summary->minor ?? 0)" icon="exclamation" />
            <x-stat-card label="MAJOR ISSUES" :value="(int) ($summary->major ?? 0)" icon="warning" tone="red" />
            <x-stat-card label="Perlu review manusia" :value="(int) ($summary->flagged ?? 0)" icon="eye" tone="sky" />
        </div>

        @if ($result)
            @php $run = $result->run; @endphp
            <section class="card p-4">
                {{-- FR-VAL-08, BR-15: konfigurasi yang dipakai run ini --}}
                <h2 class="text-sm font-semibold mb-3">Run validasi</h2>
                <dl class="grid gap-2 sm:grid-cols-3 text-sm">
                    <div><dt class="text-slate-600">Waktu</dt><dd>{{ \App\Support\Display::datetime($run->started_at) }} sampai {{ \App\Support\Display::datetime($run->finished_at) }}</dd></div>
                    <div><dt class="text-slate-600">Versi aturan dan prompt</dt><dd>Aturan v{{ $run->rule_version }} · {{ $run->prompt_version }}</dd></div>
                    <div><dt class="text-slate-600">Pencarian referensi</dt><dd>{{ $result->retrievalLabel() }}</dd></div>
                    <div><dt class="text-slate-600">Penilaian gambar</dt><dd>{{ $run->vision_used ? 'Gambar tersensor dibaca langsung oleh AI' : 'Lewat teks OCR (setiap bukti gambar yang dinilai mendukung tetap ditinjau manusia)' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-slate-600">Knowledge base</dt>
                        <dd>@foreach ((array) $run->kb_version_set as $kb){{ $kb['title'] }} v{{ $kb['version_no'] }}@if ($kb['is_dummy'] ?? false) (DUMMY)@endif{{ $loop->last ? '' : ' · ' }}@endforeach</dd></div>
                    @unless (request()->user()->isPentester())
                        <div><dt class="text-slate-600">Model AI</dt><dd class="break-all">{{ $run->model }}@if ($run->embedding_model) · embedding {{ $run->embedding_model }}@endif</dd></div>
                        <div><dt class="text-slate-600">Pemakaian</dt><dd>{{ $run->ai_calls }} panggilan AI, {{ $run->ai_retries }} ulang@if ($run->tokens_total !== null), {{ number_format($run->tokens_total, 0, ',', '.') }} token@endif</dd></div>
                    @endunless
                </dl>
                @if ($run->warnings)
                    <details class="mt-3 text-sm">
                        <summary class="cursor-pointer text-slate-700">Catatan proses ({{ count($run->warnings) }})</summary>
                        <ul class="mt-1 list-disc pl-5 text-xs text-slate-700 space-y-0.5">
                            @foreach ($run->warnings as $w)<li>{{ $w }}</li>@endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @endif

        <section class="card p-4">
            <h2 class="text-sm font-semibold mb-3">File revisi</h2>
            @if ($file)
                <dl class="grid gap-2 sm:grid-cols-3 text-sm">
                    <div><dt class="text-slate-600">File</dt><dd class="break-all">{{ $file->original_name }}</dd></div>
                    <div><dt class="text-slate-600">Format dan ukuran</dt><dd>{{ strtoupper($file->kind) }} · {{ \App\Support\Display::bytes($file->size) }}@if ($file->page_count) · {{ $file->page_count }} halaman @endif</dd></div>
                    <div><dt class="text-slate-600">Pemrosesan</dt><dd>{{ $revision->processingLabel() }}</dd></div>
                    <div class="sm:col-span-3"><dt class="text-slate-600">SHA-256</dt><dd class="font-mono text-xs break-all select-all">{{ $file->sha256 }}</dd></div>
                    @if ($revision->notes)
                        <div class="sm:col-span-3"><dt class="text-slate-600">Catatan revisi</dt><dd class="whitespace-pre-line break-words">{{ $revision->notes }}</dd></div>
                    @endif
                </dl>
            @endif
        </section>

        <section class="card">
            <h2 class="px-4 py-3 border-b border-slate-200 text-sm font-semibold">Finding</h2>
            @if ($revision->findings->isEmpty())
                @if (in_array($revision->processing_status, ['queued', 'extracting', 'validating'], true))
                    <x-empty-state title="Revisi sedang diproses." description="Daftar finding tampil setelah ekstraksi selesai." icon="spinner" />
                @else
                    <x-empty-state title="Tidak ada finding yang terbaca dari revisi ini." icon="document" />
                @endif
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($revision->findings as $f)
                        @include('reports.revisions.partials.finding-result', ['f' => $f])
                    @endforeach
                </div>
            @endif
        </section>

        @if ($revision->images->isNotEmpty())
            <section class="card">
                <h2 class="px-4 py-3 border-b border-slate-200 text-sm font-semibold">Gambar bukti ({{ $revision->images->count() }})</h2>
                @if ($revision->images->contains(fn ($i) => $i->sensor_status !== 'pending'))
                    {{-- FR-SAN-02, SEC-09: batasan sensor gambar dijelaskan kepada pengguna --}}
                    <x-warning-banner type="info" class="m-4 mb-0" title="Sensor sebelum dikirim ke AI">
                        Data sensitif (IP, hostname, email, token, kata sandi, kunci) diganti token pada teks dan ditutup pada gambar.
                        Sensor gambar memakai posisi teks hasil OCR sehingga tidak menjamin seluruh data sensitif tertutup. Pemeriksaan manusia tetap diperlukan.
                    </x-warning-banner>
                @endif
                @php $titles = $revision->findings->pluck('title', 'id'); $ordinals = $revision->findings->pluck('ordinal', 'id'); @endphp
                <ul class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($revision->images as $img)
                        <li class="rounded-md ring-1 ring-slate-200 overflow-hidden">
                            <a href="{{ route('revisions.images.show', [$revision, $img, 'original']) }}" target="_blank" rel="noopener" class="block bg-slate-50">
                                <img src="{{ route('revisions.images.show', [$revision, $img, 'original']) }}" alt="Gambar bukti {{ $img->image_ref }}" loading="lazy" class="h-40 w-full object-contain">
                            </a>
                            <div class="p-2 text-xs text-slate-700 space-y-0.5">
                                <p>@if ($img->finding_id)Finding {{ $ordinals[$img->finding_id] ?? '' }}: <span class="break-words">{{ \Illuminate\Support\Str::limit($titles[$img->finding_id] ?? '', 60) }}</span>@else<span class="text-amber-800">Tidak terhubung ke finding</span>@endif</p>
                                <p class="text-slate-600">{{ $img->width }}×{{ $img->height }}@if ($img->page) · hal. {{ $img->page }}@endif
                                    @if ($img->link_confidence) · keterkaitan {{ ['high' => 'tinggi', 'medium' => 'sedang', 'low' => 'rendah'][$img->link_confidence] ?? $img->link_confidence }}@endif
                                    @if ($img->ocr_confidence !== null) · OCR {{ round($img->ocr_confidence) }}%@endif</p>
                                <p @class(['text-amber-800' => $img->sensor_status === 'skipped', 'text-slate-600' => $img->sensor_status !== 'skipped'])>
                                    Sensor: {{ $img->sensorLabel() }}@if ($img->sensor_status === 'redacted') ({{ $img->redacted_boxes }} area)@endif
                                    @if ($img->sensor_note) · {{ $img->sensor_note }}@endif
                                    @if ($img->sanitized_storage_key)
                                        · <a href="{{ route('revisions.images.show', [$revision, $img, 'sanitized']) }}" target="_blank" rel="noopener" class="link">lihat versi sensor</a>
                                    @endif
                                </p>
                                @if ($img->sensor_status === 'skipped' && $img->finding_id)
                                    <p class="text-amber-800"><x-icon name="eye" class="inline h-3.5 w-3.5" /> Finding terkait perlu review manusia.</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-app-layout>
