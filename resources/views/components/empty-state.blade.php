@props(['title', 'description' => null, 'icon' => 'document'])
<div {{ $attributes->merge(['class' => 'text-center py-12 px-4']) }}>
    <x-icon :name="$icon" class="mx-auto h-10 w-10 text-slate-400" />
    <h3 class="mt-3 text-sm font-semibold text-slate-900">{{ $title }}</h3>
    @if ($description)<p class="mt-1 text-sm text-slate-600">{{ $description }}</p>@endif
    @if (trim($slot))<div class="mt-5">{{ $slot }}</div>@endif
</div>
