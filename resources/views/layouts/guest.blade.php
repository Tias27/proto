<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ui-v2 font-geist antialiased">
<main class="grid min-h-screen place-items-center p-4 sm:p-6">
    <div class="in grid w-full max-w-[880px] overflow-hidden rounded-[22px] bg-white p-2 shadow-card lg:grid-cols-[1fr_1.05fr]">
        {{-- Panel identitas: alur laporan yang sama dengan dashboard, versi kecil --}}
        <div class="hero hidden flex-col justify-between p-7 lg:flex">
            <div class="flex items-center gap-2.5 text-[15px] font-semibold text-white">
                <span class="grid h-8 w-8 place-items-center rounded-[9px] bg-white/10 text-glow"><x-icon name="shield" class="h-4 w-4" /></span>
                Validasi Laporan
            </div>
            <svg viewBox="0 0 360 120" class="my-8 w-full" role="img" aria-label="Alur laporan: diunggah, diproses, diperiksa sistem, dicek reviewer, disetujui">
                <defs><path id="g-main" d="M24 50 H336"/><path id="g-ret" d="M180 58 C 180 104, 24 104, 24 58"/></defs>
                <line x1="24" y1="50" x2="336" y2="50" stroke="#23524C" stroke-width="2"/>
                <path class="draw" d="M24 50 H336" stroke="#5EEAD4" stroke-opacity=".7" stroke-width="2" fill="none"/>
                <path class="draw-late" d="M180 58 C 180 104, 24 104, 24 58" stroke="#FBBF24" stroke-width="1.5" fill="none" stroke-dasharray="3 4"/>
                <g data-motion>
                    <circle r="2.5" fill="#5EEAD4"><animateMotion dur="3.2s" repeatCount="indefinite" begin="1.4s"><mpath href="#g-main"/></animateMotion></circle>
                    <circle r="2.5" fill="#FBBF24"><animateMotion dur="2.6s" repeatCount="indefinite" begin="2s"><mpath href="#g-ret"/></animateMotion></circle>
                </g>
                @foreach ([[24, 'Diunggah'], [102, 'Diproses'], [180, 'Diperiksa'], [258, 'Reviewer'], [336, 'Disetujui']] as [$x, $label])
                    <circle cx="{{ $x }}" cy="50" r="6" fill="{{ $loop->last ? '#4ADE80' : ($loop->index === 3 ? '#60A5FA' : '#5EEAD4') }}"/>
                    <text x="{{ $x }}" y="30" text-anchor="middle" class="fill-brand-100 text-[11px] font-medium">{{ $label }}</text>
                @endforeach
            </svg>
            <div>
                <p class="text-xl font-semibold leading-snug text-white">Periksa finding sebelum laporan sampai ke reviewer.</p>
                <p class="mt-2 text-[13px] text-brand-200/80">Format, CVSS, standar, dan bukti diperiksa otomatis. Catatan perbaikan langsung kembali ke pentester.</p>
            </div>
        </div>

        <div class="flex flex-col justify-center px-5 py-8 sm:px-10 sm:py-10">
            <div class="mb-7 flex items-center gap-2.5 text-[15px] font-semibold text-ink-950 lg:hidden">
                <span class="v2-logo"><x-icon name="shield" class="h-4 w-4" /></span>Validasi Laporan
            </div>
            {{ $slot }}
        </div>
    </div>
</main>
</body>
</html>
