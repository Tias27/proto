{{-- Halaman error (PRD 19): pesan umum tanpa detail teknis. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="font-sans antialiased bg-slate-50">
<main class="min-h-screen flex items-center justify-center px-4">
    <div class="card max-w-md w-full p-6 text-center">
        <p class="text-sm font-semibold text-slate-500 tabular-nums">@yield('code')</p>
        <h1 class="mt-1 text-lg font-semibold text-slate-900">@yield('title')</h1>
        <p class="mt-2 text-sm text-slate-700">@yield('message')</p>
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            @auth<a href="{{ route('dashboard') }}" class="btn-primary">Kembali ke dashboard</a>@else<a href="{{ route('login') }}" class="btn-primary">Ke halaman login</a>@endauth
        </div>
        @if ($rid = \Illuminate\Support\Facades\Context::get('request_id'))
            <p class="mt-4 text-xs text-slate-500">Kode referensi: <span class="font-mono">{{ $rid }}</span></p>
        @endif
    </div>
</main>
</body>
</html>
