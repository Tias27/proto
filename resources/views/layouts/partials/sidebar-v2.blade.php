{{-- Sidebar UI v2: menu per role (DESIGN 18); jumlah laporan yang dikembalikan tampil di menu Laporan. --}}
<div class="v2-brand">
    <span class="v2-logo"><x-icon name="shield" class="h-4 w-4" /></span>
    <span class="min-w-0">{{ config('app.name') }}<span class="block truncate text-xs font-normal text-ink-500" title="{{ config('app.company') }}">{{ config('app.company') }}</span></span>
</div>
<nav class="v2-nav" aria-label="Menu utama">
    @foreach ($menu as $item)
        @php $active = request()->routeIs(...explode('|', $item['active'])); @endphp
        <a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif>
            <x-icon :name="$item['icon']" class="h-[18px] w-[18px] shrink-0" />{{ $item['label'] }}
            @if ($item['route'] === 'reports.index' && $returnedCount)
                <span class="v2-count" title="{{ $returnedCount }} laporan dikembalikan">{{ $returnedCount }}</span>
            @endif
        </a>
    @endforeach
</nav>
<div class="v2-me">
    <a href="{{ route('profile.edit') }}" class="v2-av" title="Profil {{ $me->name }}">{{ $initials }}</a>
    <div class="min-w-0 flex-1 leading-tight">
        <p class="truncate text-[13px] font-semibold text-ink-950">{{ $me->name }}</p>
        <p class="text-xs text-ink-500">{{ $me->role->label() }}</p>
    </div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="grid h-8 w-8 place-items-center rounded-lg text-ink-400 hover:bg-canvas hover:text-ink-950" title="Keluar" aria-label="Keluar">
            <x-icon name="logout" class="h-4 w-4" />
        </button>
    </form>
</div>
