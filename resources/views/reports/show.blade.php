<x-app-layout :title="$report->project_name">
    {{-- Detail laporan dan daftar revisi (DESIGN 19.4, FR-PTR-04, FR-REV-01) --}}
    @php
        $user = auth()->user();
        $file = $current?->file;
        $latestSummary = $current ? ($summaries[$current->latestCompletedRun?->id ?? 0] ?? null) : null;
        // UI v2: yang tidak perlu dilihat pentester dilipat atau disembunyikan, langkah berikutnya ditonjolkan.
        $v2 = \App\Support\Ui::v2();
        $simple = \App\Support\Ui::simple();
    @endphp

    {{-- Kepala laporan: identitas, status, tindakan, dan alur status --}}
    <section class="card enter mb-6 overflow-hidden">
        <div class="flex flex-col gap-5 p-5 sm:p-7 lg:flex-row lg:items-start lg:justify-between">
            <div class="flex min-w-0 items-start gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl sm:text-[1.75rem] font-bold leading-tight text-ink-950 break-words">{{ $report->project_name }}</h1>
                    <p class="mt-1 text-sm text-ink-500">{{ $report->project_code }} · Revisi {{ $report->latest_revision_no }}@if ($simple) · diperbarui <span title="@dt($report->updated_at)">{{ \App\Support\Display::ago($report->updated_at) }}</span>@endif</p>
                    <x-status-badge :report="$report" class="mt-3" />
                </div>
            </div>
            <div class="flex flex-wrap gap-2 lg:justify-end">
                @if ($file && ! $file->purged_at)
                    <a href="{{ route('revisions.files.original', $current) }}" class="btn-secondary"><x-icon name="download" class="h-4 w-4" />Unduh file asli</a>
                @endif
                @if (Route::has('reports.compare') && $report->revisions->count() > 1)
                    <a href="{{ route('reports.compare', $report) }}" class="btn-secondary"><x-icon name="compare" class="h-4 w-4" />Bandingkan revisi</a>
                @endif
                @if ($canRevise && ! $v2)
                    <a href="{{ route('reports.revisions.create', $report) }}" class="btn-primary"><x-icon name="upload" class="h-4 w-4" />Unggah revisi</a>
                @endif
            </div>
        </div>
        <div class="border-t border-ink-900/[0.06] px-3 py-5 sm:px-7">
            <x-status-steps :report="$report" />
        </div>
    </section>

    <div class="space-y-5">
        @if ($v2)
            @include('reports.partials.next-step', ['issues' => $latestSummary ? (int) $latestSummary->major + (int) $latestSummary->minor : null])
        @endif

        @if ($report->status->isProcessing())
            {{-- PollingIndicator (DESIGN 11.3, 20) --}}
            <div class="card p-5 flex items-center gap-4" role="status" aria-live="polite"
                 data-poll-url="{{ route('reports.status', $report) }}" data-poll-status="{{ $report->status->value }}" data-poll-interval="{{ $pollInterval }}">
                <span class="tile bg-brand-50 text-brand-700"><x-icon name="spinner" class="h-5 w-5" /></span>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-ink-900" data-poll-label>{{ $report->statusLabelFor($user) }}</p>
                    <p class="text-sm text-ink-600" data-poll-stage>{{ $current?->stageLabel() }}@if ($current?->progress_total): {{ $current->progress_done }}/{{ $current->progress_total }}@endif</p>
                    <p class="text-xs text-ink-400" data-poll-updated>Status diperbarui otomatis setiap {{ $pollInterval }} detik.</p>
                </div>
            </div>
        @endif

        @if ($report->status === \App\Enums\ReportStatus::Failed)
            <x-warning-banner title="Laporan gagal diproses">
                {{ $current?->failure_message ?: 'Terjadi kesalahan. Silakan coba beberapa saat lagi.' }}
                @if ($current?->failure_code)<span class="text-xs">(kode {{ $current->failure_code }})</span>@endif
                @if ($user->isPentester())<p class="mt-1">Admin dapat memproses ulang laporan ini.</p>@endif
                @can('reprocess', $report)
                    <form method="POST" action="{{ route('admin.reports.reprocess', $report) }}" class="mt-2" data-confirm="Proses ulang revisi terbaru laporan ini?">
                        @csrf
                        <button class="btn-primary btn-sm"><x-icon name="arrow-uturn" class="h-4 w-4" />Proses ulang</button>
                    </form>
                @endcan
            </x-warning-banner>
        @elseif ($report->status === \App\Enums\ReportStatus::Returned && $user->isPentester() && ! $v2)
            <x-warning-banner :title="'Laporan '.$report->statusLabelFor($user)">
                Lihat catatan perbaikan pada hasil revisi terbaru, lalu unggah revisi.
            </x-warning-banner>
        @elseif ($user->isPentester() && $report->isAiReturnUnderReview() && ! $v2)
            <x-warning-banner type="info" title="Sedang ditinjau reviewer">
                Laporan dikembalikan AI dan sedang ditinjau reviewer. Revisi dapat diunggah setelah peninjauan selesai.
            </x-warning-banner>
        @endif

        @php $extractionWarnings = (array) ($current?->extraction?->warnings ?? []); @endphp
        @if ($extractionWarnings && ! $simple)
            {{-- Di v2 peringatan ini tampil di halaman hasil revisi (DESIGN 19.4), tidak diulang di sini. DOC-12: peringatan ekstraksi tampil sebagai banner (satu banner, daftar butir). --}}
            <x-warning-banner title="Peringatan ekstraksi">
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach ($extractionWarnings as $w)<li>{{ is_array($w) ? ($w['message'] ?? '') : $w }}</li>@endforeach
                </ul>
            </x-warning-banner>
        @endif

        @if ($report->notesList->whereNull('finding_id')->isNotEmpty())
            <section class="card p-5 sm:p-6">
                <h2 class="text-base font-semibold text-ink-950">Catatan reviewer</h2>
                <ul class="mt-3 space-y-3">
                    @foreach ($report->notesList->whereNull('finding_id') as $n)
                        <li class="rounded-2xl bg-canvas px-4 py-3 text-sm">
                            <p class="text-xs text-ink-500">{{ $n->author?->name }} · @dt($n->created_at)</p>
                            <p class="mt-1 whitespace-pre-line text-ink-900">{{ $n->body }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div @class(['grid grid-cols-1 gap-5 items-start', 'lg:grid-cols-[minmax(0,1fr)_20rem]' => ! $simple])>
            {{-- Revisi terbaru dan hasil ringkasnya --}}
            <section class="card p-5 sm:p-7">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-ink-950">{{ $simple ? 'Hasil pemeriksaan terbaru' : 'Revisi terbaru ('.$report->latest_revision_no.')' }}</h2>
                        @if ($current)<p class="mt-0.5 text-sm text-ink-500">Diunggah @dt($current->created_at) oleh {{ $current->uploader?->name }}</p>@endif
                    </div>
                    @if ($current)<a href="{{ route('reports.revisions.show', [$report, $current]) }}" class="{{ $simple ? 'btn-secondary' : 'btn-primary btn-sm' }}">{{ $simple ? 'Lihat hasil lengkap' : 'Lihat hasil revisi' }}<x-icon name="chevron" class="h-3.5 w-3.5" /></a>@endif
                </div>

                @if ($latestSummary && (int) $latestSummary->total > 0)
                    {{-- Ringkasan hasil (PRD 15.2): total, MAJOR, MINOR, PASS, perlu review manusia --}}
                    <div class="mt-5">@include('reports.partials.summary-tiles', ['total' => $latestSummary->total, 'major' => $latestSummary->major, 'minor' => $latestSummary->minor, 'pass' => $latestSummary->pass, 'flagged' => $latestSummary->flagged])</div>
                    @if ($v2)@include('reports.partials.legend')@endif @if (! $simple)<div class="mt-3 text-sm">@include('reports.partials.summary-inline', ['s' => $latestSummary, 'layout' => 'row'])</div>@endif
                @elseif ($current)
                    <p class="mt-5 rounded-2xl bg-canvas px-4 py-3 text-sm text-ink-500">Belum ada hasil validasi untuk revisi ini.</p>
                @endif

                @if ($file)
                    @if ($simple)<details class="group mt-5 border-t border-ink-100 pt-4 text-sm"><summary class="flex cursor-pointer list-none items-center gap-2 font-semibold text-ink-600"><x-icon name="document" class="h-4 w-4" />Info file<x-icon name="chevron" class="h-4 w-4 text-ink-400 transition-transform group-open:rotate-90" /></summary>@endif
                    <dl @class(['grid gap-4 sm:grid-cols-2 text-sm', 'mt-6 border-t border-ink-100 pt-5' => ! $simple, 'mt-4' => $simple])>
                        <div><dt>File</dt><dd class="break-all">{{ $file->original_name }}</dd></div>
                        <div><dt>Format dan ukuran</dt><dd>{{ strtoupper($file->kind) }} · {{ \App\Support\Display::bytes($file->size) }}@if ($file->page_count) · {{ $file->page_count }} halaman @endif</dd></div>
                        <div><dt>Pemrosesan</dt><dd>{{ $current->processingLabel() }}</dd></div>
                        @if ($current->extraction)
                            {{-- FR-EXT-07: jumlah finding terdeteksi dan finding yang tidak cocok template --}}
                            <div><dt>Finding terdeteksi</dt><dd>{{ $current->extraction->finding_count }}@if ($current->extraction->unmatched_count) · <span class="text-amber-800">{{ $current->extraction->unmatched_count }} tidak cocok template</span>@endif</dd></div>
                        @endif
                        <div class="sm:col-span-2"><dt>SHA-256</dt><dd class="font-mono text-xs break-all select-all text-ink-700">{{ $file->sha256 }}</dd></div>
                        @if ($file->purged_at)
                            <div class="sm:col-span-2 text-ink-700">File asli sudah dihapus sesuai kebijakan retensi pada @dt($file->purged_at).</div>
                        @endif
                    </dl>
                    @if ($simple)</details>@endif
                @endif
            </section>

            {{-- Metadata (di v2 disembunyikan: pemiliknya sendiri, kode proyek sudah di kepala laporan) --}}
            <section @class(['card p-5 sm:p-6', 'hidden' => $simple])>
                <h2 class="text-base font-semibold text-ink-950">Metadata</h2>
                <dl class="mt-4 space-y-3.5 text-sm">
                    <div><dt>Kode proyek</dt><dd>{{ $report->project_code }}</dd></div>
                    <div><dt>Pengunggah</dt><dd>{{ $report->owner?->name }}</dd></div>
                    <div><dt>Dibuat</dt><dd>@dt($report->created_at)</dd></div>
                    <div><dt>Status berubah</dt><dd>@dt($report->status_changed_at)</dd></div>
                    @if ($report->claimer && ! $user->isPentester())
                        <div><dt>Diklaim oleh</dt><dd>{{ $report->claimer->name }} (sampai @dt($report->claim_expires_at))</dd></div>
                    @endif
                    @if ($report->notes)
                        <div><dt>Catatan</dt><dd class="whitespace-pre-line break-words">{{ $report->notes }}</dd></div>
                    @endif
                </dl>
            </section>
        </div>

        {{-- Rangkaian revisi sebagai garis waktu (FR-REV-01): terbaru di atas. Di v2 hanya bila ada lebih dari satu revisi. --}}
        <section @class(['card p-5 sm:p-7', 'hidden' => $simple && $report->revisions->count() < 2])>
            <h2 class="text-base font-semibold text-ink-950">Rangkaian revisi</h2>
            <ol class="mt-5">
                @foreach ($report->revisions->sortByDesc('revision_no') as $rev)
                    @php $isCurrent = $rev->id === $report->current_revision_id; @endphp
                    <li class="relative flex gap-4 pb-6 last:pb-0">
                        @unless ($loop->last)<span class="absolute left-[1.125rem] top-10 bottom-0 w-0.5 -translate-x-1/2 bg-ink-100" aria-hidden="true"></span>@endunless
                        <span @class(['grid h-9 w-9 shrink-0 place-items-center rounded-full text-sm font-bold tabular-nums', 'bg-brand-600 text-white' => $isCurrent, 'bg-ink-100 text-ink-500' => ! $isCurrent])>{{ $rev->revision_no }}</span>
                        <div class="min-w-0 flex-1 rounded-2xl bg-canvas/70 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-bold text-ink-900">Revisi {{ $rev->revision_no }}@if ($isCurrent) <span class="ml-1 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-semibold text-brand-800">terbaru</span>@endif</p>
                                    <p class="mt-0.5 text-xs text-ink-500">@dt($rev->created_at) · {{ $rev->uploader?->name }} · {{ $rev->processingLabel() }}</p>
                                    <p class="mt-1 font-mono text-[11px] text-ink-400 break-all" title="SHA-256 {{ $rev->sha256 }}">{{ substr($rev->sha256, 0, 16) }}…</p>
                                </div>
                                <div class="flex gap-2">
                                    @if ($rev->file && ! $rev->file->purged_at)
                                        <a href="{{ route('revisions.files.original', $rev) }}" class="btn-secondary btn-sm !px-2.5" aria-label="Unduh file revisi {{ $rev->revision_no }}"><x-icon name="download" class="h-4 w-4" /></a>
                                    @endif
                                    <a href="{{ route('reports.revisions.show', [$report, $rev]) }}" class="btn-secondary btn-sm">Buka</a>
                                </div>
                            </div>
                            <div class="mt-3 text-xs">@include('reports.partials.summary-inline', ['s' => $summaries[$rev->latestCompletedRun?->id ?? 0] ?? null, 'layout' => 'row'])</div>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
</x-app-layout>
