<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $menu = \App\Support\Menu::for(auth()->user());
    $me = auth()->user();
    // UI v2 dipratinjau di role pentester dulu; role lain menyusul setelah disetujui.
    $v2 = $me->isPentester();
    $initials = collect(preg_split('~\s+~', trim($me->name)))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp
<body class="antialiased {{ $v2 ? 'ui-v2 font-geist' : 'font-sans' }}">
<a href="#konten" class="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 btn-secondary">Lompat ke konten</a>
@if ($v2)
    @include('layouts.partials.shell-v2')
@else
<div class="min-h-screen lg:flex lg:py-3 lg:pr-3">
    {{-- Bingkai teal: sidebar tampil dari lg; di bawahnya memakai tombol menu dan panel samping (DESIGN 21.2). --}}
    <aside class="hidden lg:flex lg:w-64 lg:shrink-0 lg:flex-col lg:sticky lg:top-3 lg:h-[calc(100vh-1.5rem)]">
        @include('layouts.partials.sidebar', ['menu' => $menu, 'merge' => true])
    </aside>

    <div id="mobile-nav" class="lg:hidden fixed inset-0 z-40" hidden>
        <div class="absolute inset-0 bg-ink-950/50" data-toggle="#mobile-nav"></div>
        <aside class="absolute inset-y-0 left-0 w-72 max-w-[85%] bg-brand-600 flex flex-col">
            @include('layouts.partials.sidebar', ['menu' => $menu, 'merge' => false])
        </aside>
    </div>

    <div class="sheet flex-1 min-w-0 flex flex-col bg-white lg:rounded-sheet min-h-screen lg:min-h-0">
        <header class="sheet-header sticky top-0 z-30 flex items-center gap-3 bg-white/95 backdrop-blur px-4 sm:px-6 lg:px-10 h-16 lg:rounded-t-sheet border-b border-ink-100 lg:border-0">
            <button type="button" class="lg:hidden btn-secondary !min-h-[40px] !px-3" data-toggle="#mobile-nav" aria-controls="mobile-nav" aria-expanded="false" aria-label="Buka menu">
                <x-icon name="menu" />
            </button>
            <span class="lg:hidden font-extrabold text-ink-900 truncate">{{ config('app.name') }}</span>
            <div class="ml-auto flex items-center gap-3">
                <div class="hidden sm:block text-right leading-tight">
                    <p class="text-sm font-bold text-ink-900">{{ $me->name }}</p>
                    <p class="text-xs text-ink-500">{{ $me->role->label() }}</p>
                </div>
                <a href="{{ route('profile.edit') }}" class="grid h-10 w-10 place-items-center rounded-full bg-brand-100 text-sm font-extrabold text-brand-800 hover:bg-brand-200" title="Profil {{ $me->name }}">{{ $initials }}</a>
            </div>
        </header>

        <main id="konten" class="flex-1 px-4 pb-10 pt-4 sm:px-6 lg:px-10 {{ $mainClass ?? 'max-w-7xl w-full' }}">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</div>
@endif

{{-- EvidenceViewer: pratinjau gambar dengan zoom (DESIGN 20). --}}
<dialog id="image-viewer" class="modal !max-w-5xl">
    <div class="flex items-center justify-between gap-2 border-b border-ink-200 px-4 py-2">
        <p class="text-sm text-ink-700 truncate" data-caption></p>
        <div class="flex gap-2">
            <button type="button" class="btn-secondary btn-sm" data-zoom-out aria-label="Perkecil">−</button>
            <button type="button" class="btn-secondary btn-sm" data-zoom-in aria-label="Perbesar">+</button>
            <button type="button" class="btn-secondary btn-sm" data-dialog-close>Tutup</button>
        </div>
    </div>
    <div class="max-h-[80vh] overflow-auto bg-ink-100 p-2 touch-pinch-zoom">
        <img alt="Pratinjau bukti" class="mx-auto origin-top-left transition-transform" src="data:,">
    </div>
</dialog>
@stack('dialogs')
</body>
</html>
