@props(['report' => null, 'status' => null])
@php
    /** StatusBadge (DESIGN 20, 17.2): label teks + ikon, tidak hanya warna (NFR-10). */
    $st = $status instanceof \App\Enums\ReportStatus ? $status : ($status ? \App\Enums\ReportStatus::from($status) : $report->status);
    $label = $report ? $report->statusLabelFor(auth()->user()) : $st->label();
    $classes = $st->badgeClasses();
    $icon = $st->icon();
    if ($report && auth()->user()?->isPentester() && $report->isAiReturnUnderReview()) {
        $classes = \App\Enums\ReportStatus::Returned->badgeClasses();
        $icon = \App\Enums\ReportStatus::Returned->icon();
    }
@endphp
<span {{ $attributes->merge(['class' => 'badge '.$classes]) }} data-status="{{ $st->value }}">
    <x-icon :name="$icon" class="h-3.5 w-3.5" /><span>{{ $label }}</span>
</span>
