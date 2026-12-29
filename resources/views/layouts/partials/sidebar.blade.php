<div class="flex h-16 items-center gap-2 px-5 border-b border-slate-200">
    <x-icon name="shield" class="h-7 w-7 text-indigo-600" />
    <div class="leading-tight">
        <p class="text-sm font-semibold text-slate-900">Validasi Laporan</p>
        <p class="text-xs text-slate-600">Penetration Testing</p>
    </div>
</div>
<nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1" aria-label="Menu utama">
    @foreach ($menu as $item)
        @php $active = request()->routeIs(...explode('|', $item['active'])); @endphp
        <a href="{{ route($item['route']) }}"
           class="flex items-center gap-3 rounded-md px-3 min-h-[44px] text-sm font-medium {{ $active ? 'bg-indigo-50 text-indigo-700' : 'text-slate-700 hover:bg-slate-100' }}"
           @if ($active) aria-current="page" @endif>
            <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0" />{{ $item['label'] }}
        </a>
    @endforeach
</nav>
<div class="border-t border-slate-200 p-4">
    <p class="text-sm font-medium text-slate-900 truncate">{{ auth()->user()->name }}</p>
    <p class="text-xs text-slate-600 truncate">{{ auth()->user()->role->label() }} · {{ auth()->user()->email }}</p>
    <form method="POST" action="{{ route('logout') }}" class="mt-3">
        @csrf
        <button type="submit" class="btn-secondary w-full"><x-icon name="logout" class="h-4 w-4" />Keluar</button>
    </form>
</div>
