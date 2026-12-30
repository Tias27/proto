{{--
    Kerangka UI v2 (pratinjau role pentester): sidebar terang menyatu dengan kanvas, bilah atas berisi pencarian
    dan saklar mode lengkap. $heading dan $actions opsional, dipakai halaman yang judulnya sejajar dengan bilah atas.
--}}
@php
    $returnedCount = \App\Models\Report::ownedBy($me)->where('status', \App\Enums\ReportStatus::Returned->value)->count();
    $detail = \App\Support\Ui::detail();
@endphp
<div class="min-h-screen lg:flex">
    <aside class="v2-side hidden lg:flex" aria-label="Navigasi">
        @include('layouts.partials.sidebar-v2')
    </aside>

    <div id="mobile-nav" class="lg:hidden fixed inset-0 z-40" hidden>
        <div class="absolute inset-0 bg-ink-950/40" data-toggle="#mobile-nav"></div>
        <aside class="absolute inset-y-0 left-0 flex w-72 max-w-[85%] flex-col gap-1 bg-canvas px-3.5 py-5">
            @include('layouts.partials.sidebar-v2')
        </aside>
    </div>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="v2-top">
            <button type="button" class="lg:hidden v2-chip !px-2.5" data-toggle="#mobile-nav" aria-controls="mobile-nav" aria-expanded="false" aria-label="Buka menu">
                <x-icon name="menu" class="h-5 w-5" />
            </button>
            <div class="min-w-0 flex-1 max-sm:order-last max-sm:basis-full">
                @isset($heading){{ $heading }}@endisset
            </div>
            <form method="GET" action="{{ route('reports.index') }}" role="search" class="v2-search hidden md:flex">
                <x-icon name="search" class="h-4 w-4 shrink-0" />
                <label for="top-q" class="sr-only">Cari laporan</label>
                <input id="top-q" name="q" value="{{ request()->routeIs('reports.index') ? request('q') : '' }}" maxlength="100" placeholder="Cari laporan" autocomplete="off">
            </form>
            {{-- Saklar mode lengkap: tampilkan istilah resmi, semua kolom, dan rincian teknis (untuk presentasi/tanya jawab). --}}
            <form method="POST" action="{{ route('ui.mode') }}" class="max-sm:ml-auto">
                @csrf
                <input type="hidden" name="detail" value="{{ $detail ? 0 : 1 }}">
                <button type="submit" role="switch" aria-checked="{{ $detail ? 'true' : 'false' }}" title="Tampilkan istilah resmi, semua kolom, dan rincian teknis" class="v2-chip">
                    <span class="hidden sm:inline">Mode lengkap</span><span class="sm:hidden">Lengkap</span>
                    <span @class(['relative h-[18px] w-8 rounded-full transition-colors', 'bg-brand-700' => $detail, 'bg-ink-200' => ! $detail]) aria-hidden="true">
                        <span @class(['absolute top-0.5 h-3.5 w-3.5 rounded-full bg-white shadow transition-all duration-300', 'left-4' => $detail, 'left-0.5' => ! $detail])></span>
                    </span>
                </button>
            </form>
            @isset($actions){{ $actions }}@endisset
        </header>

        <main id="konten" class="flex-1 px-4 pb-14 sm:px-6 lg:pl-2 lg:pr-7 {{ $mainClass ?? 'w-full' }}">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</div>
