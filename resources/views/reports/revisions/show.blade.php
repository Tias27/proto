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

        @if ($revision->processing_status === 'failed')
            <x-warning-banner title="Revisi gagal diproses">{{ $revision->failure_message ?: 'Terjadi kesalahan. Silakan coba beberapa saat lagi.' }}</x-warning-banner>
        @endif
        @foreach ((array) ($revision->extraction?->warnings ?? []) as $w)
            <x-warning-banner title="Peringatan ekstraksi">{{ is_array($w) ? ($w['message'] ?? '') : $w }}</x-warning-banner>
        @endforeach

        <div class="grid gap-3 grid-cols-2 lg:grid-cols-5">
            <x-stat-card label="Total finding" :value="$summary->total ?? ($revision->extraction?->finding_count ?? 0)" icon="list" />
            <x-stat-card label="PASS" :value="(int) ($summary->pass ?? 0)" icon="check" tone="emerald" />
            <x-stat-card label="MINOR ISSUES" :value="(int) ($summary->minor ?? 0)" icon="exclamation" />
            <x-stat-card label="MAJOR ISSUES" :value="(int) ($summary->major ?? 0)" icon="warning" tone="red" />
            <x-stat-card label="Perlu review manusia" :value="(int) ($summary->flagged ?? 0)" icon="eye" tone="sky" />
        </div>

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
                <ul class="divide-y divide-slate-100">
                    @foreach ($revision->findings as $f)
                        <li class="px-4 py-3 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="font-medium text-slate-900 break-words">{{ $f->ordinal }}. {{ $f->title ?: '(tanpa judul)' }}</p>
                                <p class="text-xs text-slate-600">
                                    CVSS {{ $f->cvss_score ?? '-' }}@if ($f->severity) · {{ $f->severity }}@endif
                                    @unless ($f->template_match) · <span class="text-amber-800">tidak cocok dengan template</span>@endunless
                                </p>
                            </div>
                            <x-class-badge :value="$classes[$f->id] ?? null" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-app-layout>
