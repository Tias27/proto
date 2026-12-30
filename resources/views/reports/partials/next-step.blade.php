{{--
    Langkah berikutnya untuk pentester (UI v2): satu panel yang menjelaskan keadaan laporan dan tindakan
    berikutnya, menggantikan banner status. Butuh $report, $canRevise; opsional $issues (jumlah finding
    yang perlu diperbaiki) dan $onResults (sudah di halaman hasil).
--}}
@php
    $S = \App\Enums\ReportStatus::class;
    $issues = $issues ?? null;
    $onResults = $onResults ?? false;
    $latestUrl = $report->current_revision_id ? route('reports.revisions.show', [$report, $report->current_revision_id]) : null;
    $panel = match (true) {
        $report->status === $S::Returned => [
            'dot' => 'bg-red-400',
            'title' => $report->status_source === 'reviewer' ? 'Dikembalikan reviewer, perlu diperbaiki' : 'Dikembalikan AI, perlu diperbaiki',
            'body' => ($issues ? $issues.' finding perlu diperbaiki. ' : '').'Ikuti catatan perbaikan di setiap finding, lalu unggah revisi.',
        ],
        $report->isAiReturnUnderReview() => [
            'dot' => 'bg-sky-400',
            'title' => 'Sedang ditinjau reviewer',
            'body' => 'Laporan dikembalikan AI dan sedang ditinjau reviewer. Revisi dapat diunggah setelah peninjauan selesai.',
        ],
        $report->status === $S::PendingReview, $report->status === $S::InReview => [
            'dot' => 'bg-sky-400',
            'title' => $report->status === $S::InReview ? 'Sedang dicek reviewer' : 'Menunggu dicek reviewer',
            'body' => 'Hasil pemeriksaan sistem sudah diteruskan ke reviewer. Belum ada yang perlu Anda lakukan.',
        ],
        $report->status === $S::Approved && $report->status_source === 'ai' => [
            'dot' => 'bg-emerald-400',
            'title' => 'Lolos pemeriksaan',
            'body' => 'Tidak ada finding yang perlu perbaikan besar. Catatan perbaikan kecil, kalau ada, tetap bisa dibaca di hasil pemeriksaan.',
        ],
        $report->status === $S::Approved => [
            'dot' => 'bg-emerald-400',
            'title' => 'Laporan disetujui',
            'body' => 'Reviewer sudah menyetujui laporan ini. Tidak ada yang perlu Anda lakukan.',
        ],
        default => null,
    };
@endphp
@if ($panel)
    <section class="callout" aria-label="Langkah berikutnya">
        <div class="flex min-w-0 flex-1 items-start gap-3">
            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $panel['dot'] }}" aria-hidden="true"></span>
            <div class="min-w-0">
                <p class="font-semibold">{{ $panel['title'] }}</p>
                <p class="mt-0.5 text-sm text-ink-300">{{ $panel['body'] }}</p>
            </div>
        </div>
        @if ($report->status === $S::Returned)
            <div class="flex flex-wrap gap-2 pl-5 sm:pl-0">
                @if (! $onResults && $latestUrl)<a href="{{ $latestUrl }}" class="btn-secondary">Lihat yang perlu diperbaiki</a>@endif
                @if ($canRevise)<a href="{{ route('reports.revisions.create', $report) }}" class="btn-primary"><x-icon name="upload" class="h-4 w-4" />Unggah revisi</a>@endif
            </div>
        @elseif ($report->status === $S::Approved && ! $onResults && $latestUrl)
            <div class="flex flex-wrap gap-2 pl-5 sm:pl-0"><a href="{{ $latestUrl }}" class="btn-secondary">Lihat hasil pemeriksaan</a></div>
        @endif
    </section>
@endif
