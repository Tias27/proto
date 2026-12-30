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
                <span class="leading-tight">{{ config('app.name') }}<span class="block text-xs font-normal text-brand-200/80">{{ config('app.company') }}</span></span>
            </div>
            @php
                $review = \App\Support\Ui::review();
                $nodes = $review
                    ? [[24, 'Diunggah', '#5EEAD4'], [102, 'Diproses', '#5EEAD4'], [180, 'Diperiksa', '#5EEAD4'], [258, 'Reviewer', '#60A5FA'], [336, 'Disetujui', '#4ADE80']]
                    : [[24, 'Diunggah', '#5EEAD4'], [128, 'Diproses', '#5EEAD4'], [232, 'Diperiksa', '#5EEAD4'], [336, 'Lolos', '#4ADE80']];
                $retX = $review ? 180 : 232; // revisi kembali dari tahap pemeriksaan sistem
                $ret = "M{$retX} 58 C {$retX} 104, 24 104, 24 58";
            @endphp
            <svg viewBox="0 0 360 120" class="my-8 w-full" role="img" aria-label="Alur laporan: {{ $review ? 'diunggah, diproses, diperiksa sistem, dicek reviewer, disetujui' : 'diunggah, diproses, diperiksa sistem, lolos pemeriksaan; perbaikan besar kembali ke pentester' }}">
                <defs><path id="g-main" d="M24 50 H336"/><path id="g-ret" d="{{ $ret }}"/></defs>
                <line x1="24" y1="50" x2="336" y2="50" stroke="#23524C" stroke-width="2"/>
                <path class="draw" pathLength="100" d="M24 50 H336" stroke="#5EEAD4" stroke-opacity=".7" stroke-width="2" fill="none"/>
                <path class="draw-late" pathLength="100" d="{{ $ret }}" stroke="#FBBF24" stroke-width="1.5" fill="none" stroke-dasharray="3 4"/>
                <g data-motion>
                    <circle r="2.5" fill="#5EEAD4"><animateMotion dur="3.2s" repeatCount="indefinite" begin="1.4s"><mpath href="#g-main"/></animateMotion></circle>
                    <circle r="2.5" fill="#FBBF24"><animateMotion dur="2.6s" repeatCount="indefinite" begin="2s"><mpath href="#g-ret"/></animateMotion></circle>
                </g>
                @foreach ($nodes as [$x, $label, $fill])
                    <circle cx="{{ $x }}" cy="50" r="6" fill="{{ $fill }}"/>
                    <text x="{{ $x }}" y="30" text-anchor="middle" class="fill-brand-100 text-[11px] font-medium">{{ $label }}</text>
                @endforeach
            </svg>
            <div>
                <p class="text-xl font-semibold leading-snug text-white">{{ $review ? 'Periksa finding sebelum laporan sampai ke reviewer.' : 'Periksa setiap finding sebelum laporan dikirim.' }}</p>
                <p class="mt-2 text-[13px] text-brand-200/80">Format, CVSS, standar, dan bukti diperiksa otomatis. Catatan perbaikan langsung kembali ke pentester.</p>
            </div>
        </div>

        <div class="flex flex-col justify-center px-5 py-8 sm:px-10 sm:py-10">
            <div class="mb-7 flex items-center gap-2.5 text-[15px] font-semibold text-ink-950 lg:hidden">
                <span class="v2-logo"><x-icon name="shield" class="h-4 w-4" /></span>
                <span class="leading-tight">{{ config('app.name') }}<span class="block text-xs font-normal text-ink-500">{{ config('app.company') }}</span></span>
            </div>
            {{ $slot }}
        </div>
    </div>
</main>
</body>
</html>
