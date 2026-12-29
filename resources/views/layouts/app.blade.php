<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans antialiased">
@php $menu = \App\Support\Menu::for(auth()->user()); @endphp
<div class="min-h-screen lg:flex">
    {{-- Sidebar tampil dari lg; di bawahnya memakai tombol menu dan panel samping (DESIGN 21.2). --}}
    <aside id="sidebar" class="hidden lg:flex lg:w-64 lg:shrink-0 lg:flex-col bg-white border-r border-slate-200 lg:sticky lg:top-0 lg:h-screen">
        @include('layouts.partials.sidebar', ['menu' => $menu])
    </aside>

    <div id="mobile-nav" class="lg:hidden fixed inset-0 z-40" hidden>
        <div class="absolute inset-0 bg-slate-900/50" data-toggle="#mobile-nav"></div>
        <aside class="absolute inset-y-0 left-0 w-72 max-w-[85%] bg-white shadow-xl flex flex-col">
            @include('layouts.partials.sidebar', ['menu' => $menu])
        </aside>
    </div>

    <div class="flex-1 min-w-0 flex flex-col">
        <header class="lg:hidden sticky top-0 z-30 flex items-center gap-3 bg-white border-b border-slate-200 px-4 h-14">
            <button type="button" class="btn-secondary !min-h-[44px] !px-3" data-toggle="#mobile-nav" aria-controls="mobile-nav" aria-expanded="false" aria-label="Buka menu">
                <x-icon name="menu" />
            </button>
            <span class="font-semibold text-slate-900 truncate">{{ config('app.name') }}</span>
        </header>

        <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8 {{ $mainClass ?? 'max-w-7xl w-full mx-auto' }}">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</div>

{{-- EvidenceViewer: pratinjau gambar dengan zoom (DESIGN 20). --}}
<dialog id="image-viewer" class="modal !max-w-5xl">
    <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-4 py-2">
        <p class="text-sm text-slate-700 truncate" data-caption></p>
        <div class="flex gap-2">
            <button type="button" class="btn-secondary btn-sm" data-zoom-out aria-label="Perkecil">−</button>
            <button type="button" class="btn-secondary btn-sm" data-zoom-in aria-label="Perbesar">+</button>
            <button type="button" class="btn-secondary btn-sm" data-dialog-close>Tutup</button>
        </div>
    </div>
    <div class="max-h-[80vh] overflow-auto bg-slate-100 p-2 touch-pinch-zoom">
        <img alt="Pratinjau bukti" class="mx-auto origin-top-left transition-transform" src="data:,">
    </div>
</dialog>
@stack('dialogs')
</body>
</html>
