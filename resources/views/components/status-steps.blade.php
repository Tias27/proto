@props(['report'])
@php
    /*
     * Langkah alur laporan (DESIGN 11): diunggah -> diproses -> validasi -> review -> disetujui.
     * Status per langkah: done, current, error, todo. Label langkah yang sedang aktif mengikuti status laporan.
     * Tanpa tahap reviewer: diunggah -> diproses -> validasi -> lolos pemeriksaan. Laporan yang masih punya jejak
     * reviewer (menunggu/sedang direview, dikembalikan atau disetujui reviewer) tetap memakai lima langkah.
     */
    $S = \App\Enums\ReportStatus::class;
    $st = $report->status;
    $byReviewer = $st === $S::Returned && $report->status_source === 'reviewer';
    $withReview = \App\Support\Ui::review() || $byReviewer || in_array($st, [$S::PendingReview, $S::InReview], true)
        || ($st === $S::Approved && $report->status_source !== 'ai');
    [$at, $state] = match (true) {
        $st === $S::Queued => [1, 'current'],
        $st === $S::Extracting => [1, 'current'],
        $st === $S::Validating => [2, 'current'],
        $st === $S::Failed => [1, 'error'],
        $st === $S::Returned && ! $byReviewer => [2, 'error'],
        $byReviewer => [3, 'error'],
        $report->isAiReturnUnderReview() => [3, 'current'],
        $st === $S::PendingReview, $st === $S::InReview => [3, 'current'],
        $st === $S::Approved => [$withReview ? 5 : 4, 'done'],
        default => [0, 'current'],
    };
    $steps = $withReview
        ? ['Diunggah', 'Diproses', 'Diperiksa sistem', 'Dicek reviewer', 'Disetujui']
        : ['Diunggah', 'Diproses', 'Diperiksa sistem', 'Lolos pemeriksaan'];
    $active = match (true) {
        $st === $S::Failed => 'Gagal diproses',
        $st === $S::Returned => $byReviewer ? 'Dikembalikan reviewer' : 'Dikembalikan AI',
        $report->isAiReturnUnderReview() => 'Ditinjau reviewer',
        $st === $S::PendingReview => 'Menunggu review',
        $st === $S::InReview => 'Sedang direview',
        default => null,
    };
@endphp
<ol {{ $attributes->merge(['class' => 'flex items-start']) }} aria-label="Alur laporan">
    @foreach ($steps as $i => $label)
        @php
            $s = $i < $at ? 'done' : ($i === $at ? $state : 'todo');
            $text = $i === $at && $active ? $active : $label;
        @endphp
        <li class="relative flex flex-1 flex-col items-center text-center" @if ($i === $at) aria-current="step" @endif>
            @unless ($loop->first)
                <span @class(['absolute right-1/2 top-3.5 -z-0 h-px w-full', 'bg-brand-500' => $i <= $at && $s !== 'todo', 'bg-ink-900/10' => $s === 'todo']) aria-hidden="true"></span>
            @endunless
            <span @class([
                'relative z-10 grid h-7 w-7 shrink-0 place-items-center rounded-full text-xs font-semibold ring-4 ring-white',
                'bg-brand-600 text-white' => $s === 'done',
                'bg-white text-brand-700 outline outline-2 outline-brand-500' => $s === 'current',
                'bg-red-500 text-white' => $s === 'error',
                'bg-white text-ink-400 outline outline-1 outline-ink-900/15' => $s === 'todo',
            ])>
                @if ($s === 'done')<x-icon name="check" class="h-3.5 w-3.5" />
                @elseif ($s === 'error')<x-icon :name="$st === $S::Failed ? 'exclamation' : 'arrow-uturn'" class="h-3.5 w-3.5" />
                @else{{ $i + 1 }}@endif
            </span>
            <span @class(['mt-2 px-1 text-xs leading-tight', 'font-semibold text-ink-900' => $i === $at, 'text-ink-500' => $i !== $at, 'text-red-700' => $s === 'error'])>{{ $text }}</span>
            <span class="sr-only">({{ ['done' => 'selesai', 'current' => 'sedang berlangsung', 'error' => 'perlu tindakan', 'todo' => 'belum'][$s] }})</span>
        </li>
    @endforeach
</ol>
