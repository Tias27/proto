<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans antialiased">
<div class="min-h-screen p-3 sm:p-5 flex">
    <div class="flex-1 grid lg:grid-cols-[1.1fr_1fr] rounded-sheet overflow-hidden bg-white">
        {{-- Panel ilustrasi: laporan yang sedang diperiksa --}}
        <div class="relative hidden lg:flex flex-col justify-between bg-gradient-to-br from-mist via-brand-50 to-sky-50 p-10">
            <div class="flex items-center gap-2.5 text-brand-800">
                <span class="grid h-9 w-9 place-items-center rounded-full bg-white"><x-icon name="shield" class="h-5 w-5" /></span>
                <span class="font-extrabold">Validasi Laporan</span>
            </div>
            <svg viewBox="0 0 420 320" class="w-full max-w-lg mx-auto" role="img" aria-label="Ilustrasi laporan yang diperiksa dengan kaca pembesar">
                <ellipse cx="210" cy="296" rx="170" ry="14" fill="#B0DDD9" opacity=".6"/>
                <circle cx="330" cy="70" r="34" fill="#F6C1CF"/>
                <circle cx="78" cy="112" r="18" fill="#FFD873"/>
                <rect x="110" y="40" width="190" height="240" rx="22" fill="#fff" stroke="#22304F" stroke-width="3"/>
                <rect x="136" y="68" width="96" height="12" rx="6" fill="#22304F"/>
                <rect x="136" y="88" width="138" height="8" rx="4" fill="#D6DEE8"/>
                <g>
                    <rect x="136" y="118" width="138" height="34" rx="12" fill="#EEF7F6"/>
                    <circle cx="153" cy="135" r="7" fill="#10B981"/>
                    <rect x="168" y="131" width="86" height="8" rx="4" fill="#8C9AB0"/>
                    <rect x="136" y="160" width="138" height="34" rx="12" fill="#FFF7DB"/>
                    <circle cx="153" cy="177" r="7" fill="#F59E0B"/>
                    <rect x="168" y="173" width="70" height="8" rx="4" fill="#8C9AB0"/>
                    <rect x="136" y="202" width="138" height="34" rx="12" fill="#FDECEC"/>
                    <circle cx="153" cy="219" r="7" fill="#EF4444"/>
                    <rect x="168" y="215" width="94" height="8" rx="4" fill="#8C9AB0"/>
                </g>
                <g transform="translate(262 178)">
                    <line x1="44" y1="44" x2="78" y2="78" stroke="#22304F" stroke-width="12" stroke-linecap="round"/>
                    <circle cx="26" cy="26" r="40" fill="#D7EEEC" fill-opacity=".85" stroke="#23767E" stroke-width="8"/>
                    <path d="M10 27 l11 11 l21 -23" fill="none" stroke="#23767E" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
                </g>
            </svg>
            <p class="text-ink-700 max-w-sm">Periksa kelengkapan dan kesesuaian finding sebelum laporan sampai ke reviewer.</p>
        </div>

        <div class="flex flex-col justify-center px-6 py-10 sm:px-12">
            <div class="w-full max-w-sm mx-auto">
                <div class="lg:hidden flex items-center gap-2.5 text-brand-800 mb-8">
                    <span class="grid h-9 w-9 place-items-center rounded-full bg-mist"><x-icon name="shield" class="h-5 w-5" /></span>
                    <span class="font-extrabold">Validasi Laporan</span>
                </div>
                {{ $slot }}
            </div>
        </div>
    </div>
</div>
</body>
</html>
