@props(['type' => 'warning', 'title' => null])
{{-- WarningBanner (DESIGN 20): informasi atau peringatan, tidak memakai merah. --}}
@php $classes = $type === 'info' ? 'bg-sky-50 text-sky-900 ring-sky-200' : 'bg-amber-50 text-amber-900 ring-amber-200'; @endphp
<div {{ $attributes->merge(['class' => 'flex gap-3 rounded-md px-4 py-3 text-sm ring-1 '.$classes]) }} role="note">
    <x-icon :name="$type === 'info' ? 'info' : 'warning'" class="h-5 w-5 shrink-0" />
    <div class="flex-1 space-y-1">
        @if ($title)<p class="font-semibold">{{ $title }}</p>@endif
        <div>{{ $slot }}</div>
    </div>
</div>
