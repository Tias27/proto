@props(['label', 'value', 'icon' => null, 'href' => null, 'tone' => 'ink'])
@php
// Ikon dalam kotak berwarna lembut; warna mengikuti arti status (DESIGN 17.1).
$tones = [
    'ink' => 'bg-ink-100 text-ink-600', 'red' => 'bg-red-50 text-red-600', 'amber' => 'bg-amber-50 text-amber-700',
    'emerald' => 'bg-emerald-50 text-emerald-700', 'sky' => 'bg-sky-50 text-sky-700', 'indigo' => 'bg-brand-50 text-brand-700',
];
$tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'card p-4 flex items-center gap-3.5'.($href ? ' hover:ring-brand-300 hover:bg-mist/40 transition-colors' : '')]) }}>
    @if ($icon)<span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl {{ $tones[$tone] ?? $tones['ink'] }}"><x-icon :name="$icon" class="h-5 w-5" /></span>@endif
    <div class="min-w-0">
        <p class="text-2xl font-extrabold leading-none tabular-nums text-ink-900">{{ $value }}</p>
        <p class="mt-1.5 text-xs font-semibold text-ink-500">{{ $label }}</p>
    </div>
</{{ $tag }}>
