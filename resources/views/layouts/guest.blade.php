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
<div class="min-h-screen flex flex-col items-center justify-center px-4 py-10">
    <div class="flex flex-col items-center gap-2 mb-6 text-center">
        <x-icon name="shield" class="h-12 w-12 text-indigo-600" />
        <h1 class="text-lg font-semibold text-slate-900">{{ config('app.name') }}</h1>
        <p class="text-sm text-slate-600">Aplikasi internal. Gunakan akun Anda sendiri.</p>
    </div>
    <div class="w-full max-w-sm card p-6">
        {{ $slot }}
    </div>
</div>
</body>
</html>
