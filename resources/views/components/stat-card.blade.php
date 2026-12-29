@props(['label', 'value', 'icon' => null, 'href' => null, 'tone' => 'slate'])
@php
$tones = ['slate' => 'text-slate-600', 'red' => 'text-red-600', 'amber' => 'text-amber-600', 'emerald' => 'text-emerald-600', 'sky' => 'text-sky-700', 'indigo' => 'text-indigo-600'];
$tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'card p-4 flex items-start gap-3'.($href ? ' hover:ring-indigo-300' : '')]) }}>
    @if ($icon)<x-icon :name="$icon" class="h-6 w-6 shrink-0 {{ $tones[$tone] ?? $tones['slate'] }}" />@endif
    <div class="min-w-0">
        <p class="text-xs font-medium text-slate-600">{{ $label }}</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $value }}</p>
    </div>
</{{ $tag }}>
