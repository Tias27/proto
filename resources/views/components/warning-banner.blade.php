@props(['type' => 'warning', 'title' => null])
{{-- WarningBanner (DESIGN 20): informasi atau peringatan, tidak memakai merah. --}}
@php $classes = $type === 'info' ? 'bg-sky-50 text-sky-950' : 'bg-amber-50 text-amber-950'; @endphp
<div {{ $attributes->merge(['class' => 'flex gap-3 rounded-2xl px-4 py-3.5 text-sm '.$classes]) }} role="note">
    <x-icon :name="$type === 'info' ? 'info' : 'warning'" class="h-5 w-5 shrink-0 {{ $type === 'info' ? 'text-sky-700' : 'text-amber-700' }}" />
    <div class="flex-1 space-y-1">
        @if ($title)<p class="font-bold">{{ $title }}</p>@endif
        <div>{{ $slot }}</div>
    </div>
</div>
