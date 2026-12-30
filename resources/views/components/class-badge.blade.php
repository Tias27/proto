@props(['value' => null, 'overridden' => false])
@php
    /** ClassBadge (DESIGN 20). Varian override memakai ikon pensil. */
    $cls = $value instanceof \App\Enums\FindingClass ? $value : ($value ? \App\Enums\FindingClass::tryFrom($value) : null);
@endphp
@if ($cls)
    <span {{ $attributes->merge(['class' => 'badge '.$cls->badgeClasses()]) }} title="{{ $cls->label() }}: {{ $cls->meaning() }}">
        <x-icon :name="$overridden ? 'pencil' : $cls->icon()" class="h-3.5 w-3.5" />
        <span>{{ \App\Support\Ui::classLabel($cls) }}@if ($overridden) <span class="sr-only">(override reviewer)</span>@endif</span>
    </span>
@else
    <span {{ $attributes->merge(['class' => 'badge text-ink-600 bg-ink-50 ring-ink-200']) }}>Belum ada</span>
@endif
