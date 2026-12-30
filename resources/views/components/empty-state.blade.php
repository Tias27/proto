@props(['title', 'description' => null, 'icon' => 'document'])
<div {{ $attributes->merge(['class' => 'text-center py-12 px-4']) }}>
    <span class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-mist text-brand-600"><x-icon :name="$icon" class="h-7 w-7" /></span>
    <h3 class="mt-4 text-base font-extrabold text-ink-900">{{ $title }}</h3>
    @if ($description)<p class="mt-1 text-sm text-ink-500 max-w-sm mx-auto">{{ $description }}</p>@endif
    @if (trim($slot))<div class="mt-5">{{ $slot }}</div>@endif
</div>
