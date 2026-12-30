{{-- Menu per role (DESIGN 18). $merge: item aktif menyatu dengan lembar kerja (desktop). --}}
<div class="flex h-16 items-center gap-2.5 px-6 text-white">
    <span class="grid h-9 w-9 place-items-center rounded-full bg-white/15"><x-icon name="shield" class="h-5 w-5" /></span>
    <div class="min-w-0 leading-tight">
        <p class="text-[15px] font-extrabold">{{ config('app.name') }}</p>
        <p class="truncate text-xs text-brand-100" title="{{ config('app.company') }}">{{ config('app.company') }}</p>
    </div>
</div>
<nav class="flex-1 overflow-y-auto py-5 space-y-1.5 {{ $merge ? 'nav-merge pl-4' : 'px-4' }}" aria-label="Menu utama">
    @foreach ($menu as $item)
        @php $active = request()->routeIs(...explode('|', $item['active'])); @endphp
        <a href="{{ route($item['route']) }}" class="nav-item" @if ($active) aria-current="page" @endif>
            <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0" />{{ $item['label'] }}
        </a>
    @endforeach
</nav>
<div class="p-4">
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="nav-item w-full"><x-icon name="logout" class="h-5 w-5" />Keluar</button>
    </form>
</div>
