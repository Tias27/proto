<x-app-layout :title="$report->project_name">
    {{-- Detail laporan dan daftar revisi (DESIGN 19.4, FR-PTR-04, FR-REV-01) --}}
    @php
        $user = auth()->user();
        $file = $current?->file;
    @endphp

    <x-page-header :title="$report->project_name" :subtitle="$report->project_code.' · Revisi '.$report->latest_revision_no">
        <x-status-badge :report="$report" class="self-center" />
        @if ($file && ! $file->purged_at)
            <a href="{{ route('revisions.files.original', $current) }}" class="btn-secondary"><x-icon name="download" class="h-4 w-4" />Unduh file asli</a>
        @endif
        @if ($canRevise)
            <a href="{{ route('reports.revisions.create', $report) }}" class="btn-primary"><x-icon name="upload" class="h-4 w-4" />Unggah revisi</a>
        @endif
        @if (Route::has('reports.compare') && $report->revisions->count() > 1)
            <a href="{{ route('reports.compare', $report) }}" class="btn-secondary"><x-icon name="compare" class="h-4 w-4" />Bandingkan revisi</a>
        @endif
    </x-page-header>

    <div class="space-y-4">
        @if ($report->status->isProcessing())
            {{-- PollingIndicator (DESIGN 11.3, 20) --}}
            <div class="card p-5 flex items-center gap-3" role="status" aria-live="polite"
                 data-poll-url="{{ route('reports.status', $report) }}" data-poll-status="{{ $report->status->value }}" data-poll-interval="{{ $pollInterval }}">
                <x-icon name="spinner" class="h-5 w-5 text-brand-600 animate-spin" />
                <div class="min-w-0">
                    <p class="text-sm font-medium text-ink-900" data-poll-label>{{ $report->statusLabelFor($user) }}</p>
                    <p class="text-xs text-ink-600" data-poll-stage>{{ $current?->stageLabel() }}@if ($current?->progress_total): {{ $current->progress_done }}/{{ $current->progress_total }}@endif</p>
                    <p class="text-xs text-ink-500" data-poll-updated>Status diperbarui otomatis setiap {{ $pollInterval }} detik.</p>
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
        @elseif ($report->status === \App\Enums\ReportStatus::Returned && $user->isPentester())
            <x-warning-banner :title="'Laporan '.$report->statusLabelFor($user)">
                Lihat catatan perbaikan pada hasil revisi terbaru, lalu unggah revisi.
            </x-warning-banner>
        @elseif ($user->isPentester() && $report->isAiReturnUnderReview())
            <x-warning-banner type="info" title="Sedang ditinjau reviewer">
                Laporan dikembalikan AI dan sedang ditinjau reviewer. Revisi dapat diunggah setelah peninjauan selesai.
            </x-warning-banner>
        @endif

        @php $extractionWarnings = (array) ($current?->extraction?->warnings ?? []); @endphp
        @if ($extractionWarnings)
            {{-- DOC-12: peringatan ekstraksi tampil sebagai banner (satu banner, daftar butir). --}}
            <x-warning-banner title="Peringatan ekstraksi">
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach ($extractionWarnings as $w)<li>{{ is_array($w) ? ($w['message'] ?? '') : $w }}</li>@endforeach
                </ul>
            </x-warning-banner>
        @endif

        @if ($report->notesList->whereNull('finding_id')->isNotEmpty())
            <section class="card">
                <h2 class="px-5 pt-5 pb-3 text-base font-extrabold">Catatan reviewer</h2>
                <ul class="divide-y divide-ink-100">
                    @foreach ($report->notesList->whereNull('finding_id') as $n)
                        <li class="px-4 py-3 text-sm">
                            <p class="text-xs text-ink-600">{{ $n->author?->name }} · @dt($n->created_at)</p>
                            <p class="mt-1 whitespace-pre-line text-ink-900">{{ $n->body }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="grid gap-4 lg:grid-cols-3">
            <section class="card p-5 lg:col-span-1">
                <h2 class="text-base font-extrabold mb-3">Metadata</h2>
                <dl class="space-y-2 text-sm">
                    <div><dt class="text-ink-600">Kode proyek</dt><dd class="text-ink-900">{{ $report->project_code }}</dd></div>
                    <div><dt class="text-ink-600">Pengunggah</dt><dd class="text-ink-900">{{ $report->owner?->name }}</dd></div>
                    <div><dt class="text-ink-600">Dibuat</dt><dd class="text-ink-900">@dt($report->created_at)</dd></div>
                    <div><dt class="text-ink-600">Status berubah</dt><dd class="text-ink-900">@dt($report->status_changed_at)</dd></div>
                    @if ($report->claimer && ! $user->isPentester())
                        <div><dt class="text-ink-600">Diklaim oleh</dt><dd class="text-ink-900">{{ $report->claimer->name }} (sampai @dt($report->claim_expires_at))</dd></div>
                    @endif
                    @if ($report->notes)
                        <div><dt class="text-ink-600">Catatan</dt><dd class="text-ink-900 whitespace-pre-line break-words">{{ $report->notes }}</dd></div>
                    @endif
                </dl>
            </section>

            <section class="card p-5 lg:col-span-2">
                <div class="flex items-start justify-between gap-2 mb-3">
                    <h2 class="text-base font-extrabold">Revisi terbaru ({{ $report->latest_revision_no }})</h2>
                    @if ($current)<a href="{{ route('reports.revisions.show', [$report, $current]) }}" class="link text-sm">Lihat hasil revisi</a>@endif
                </div>
                @if ($file)
                    <dl class="grid gap-2 sm:grid-cols-2 text-sm">
                        <div><dt class="text-ink-600">File</dt><dd class="text-ink-900 break-all">{{ $file->original_name }}</dd></div>
                        <div><dt class="text-ink-600">Format dan ukuran</dt><dd class="text-ink-900">{{ strtoupper($file->kind) }} · {{ \App\Support\Display::bytes($file->size) }}@if ($file->page_count) · {{ $file->page_count }} halaman @endif</dd></div>
                        <div class="sm:col-span-2"><dt class="text-ink-600">SHA-256</dt><dd class="font-mono text-xs text-ink-900 break-all select-all">{{ $file->sha256 }}</dd></div>
                        <div><dt class="text-ink-600">Diunggah</dt><dd class="text-ink-900">@dt($current->created_at) oleh {{ $current->uploader?->name }}</dd></div>
                        <div><dt class="text-ink-600">Pemrosesan</dt><dd class="text-ink-900">{{ $current->processingLabel() }}</dd></div>
                        @if ($current->extraction)
                            {{-- FR-EXT-07: jumlah finding terdeteksi dan finding yang tidak cocok template --}}
                            <div><dt class="text-ink-600">Finding terdeteksi</dt><dd class="text-ink-900">{{ $current->extraction->finding_count }}@if ($current->extraction->unmatched_count) · <span class="text-amber-800">{{ $current->extraction->unmatched_count }} tidak cocok template</span>@endif</dd></div>
                        @endif
                        @if ($file->purged_at)
                            <div class="sm:col-span-2 text-ink-700">File asli sudah dihapus sesuai kebijakan retensi pada @dt($file->purged_at).</div>
                        @endif
                    </dl>
                    @php $s = $summaries[$current->latestCompletedRun?->id ?? 0] ?? null; @endphp
                    <div class="mt-3 text-sm">@include('reports.partials.summary-inline', ['s' => $s])</div>
                @endif
            </section>
        </div>

        <section class="card">
            <h2 class="px-5 pt-5 pb-3 text-base font-extrabold">Rangkaian revisi</h2>
            <div class="hidden md:block table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">Revisi</th><th scope="col">Diunggah</th><th scope="col">Pengunggah</th><th scope="col">SHA-256</th><th scope="col">Pemrosesan</th><th scope="col">Hasil ringkas</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody class="divide-y divide-ink-100 bg-white">
                    @foreach ($report->revisions->sortByDesc('revision_no') as $rev)
                        <tr>
                            <td class="tabular-nums font-medium">{{ $rev->revision_no }}@if ($rev->id === $report->current_revision_id) <span class="text-xs text-ink-600">(terbaru)</span>@endif</td>
                            <td class="whitespace-nowrap">@dt($rev->created_at)</td>
                            <td>{{ $rev->uploader?->name }}</td>
                            <td class="font-mono text-xs" title="{{ $rev->sha256 }}">{{ substr($rev->sha256, 0, 12) }}…</td>
                            <td>{{ $rev->processingLabel() }}</td>
                            <td class="text-xs">@include('reports.partials.summary-inline', ['s' => $summaries[$rev->latestCompletedRun?->id ?? 0] ?? null])</td>
                            <td class="whitespace-nowrap text-right space-x-2">
                                <a href="{{ route('reports.revisions.show', [$report, $rev]) }}" class="btn-secondary btn-sm">Buka</a>
                                @if ($rev->file && ! $rev->file->purged_at)
                                    <a href="{{ route('revisions.files.original', $rev) }}" class="btn-secondary btn-sm" aria-label="Unduh file revisi {{ $rev->revision_no }}"><x-icon name="download" class="h-4 w-4" /></a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <ul class="md:hidden divide-y divide-ink-100">
                @foreach ($report->revisions->sortByDesc('revision_no') as $rev)
                    <li class="p-4 space-y-1 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <a href="{{ route('reports.revisions.show', [$report, $rev]) }}" class="link font-medium">Revisi {{ $rev->revision_no }}</a>
                            <span class="text-xs text-ink-600">{{ $rev->processingLabel() }}</span>
                        </div>
                        <p class="text-xs text-ink-600">@dt($rev->created_at) · {{ $rev->uploader?->name }}</p>
                        <p class="font-mono text-xs break-all text-ink-700">{{ $rev->sha256 }}</p>
                        <div class="text-xs">@include('reports.partials.summary-inline', ['s' => $summaries[$rev->latestCompletedRun?->id ?? 0] ?? null])</div>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-app-layout>
