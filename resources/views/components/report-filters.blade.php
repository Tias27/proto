@props(['filters' => [], 'statuses' => [], 'compact' => false])
{{-- Filter daftar laporan (DESIGN 19.5): status, rentang tanggal, pencarian. Panel dapat dibuka di mobile. --}}
@php $active = \App\Support\ReportFilters::active($filters); @endphp
<div class="mb-4">
    <button type="button" class="btn-secondary md:hidden w-full justify-center" data-toggle="#report-filters" data-toggle-class="max-md:hidden" aria-controls="report-filters" aria-expanded="{{ $active ? 'true' : 'false' }}">
        <x-icon name="search" class="h-4 w-4" />Filter{{ $active ? ' (aktif)' : '' }}
    </button>
    {{-- compact: bilah alat satu baris (UI v2); selain itu panel kartu berkolom. --}}
    <form id="report-filters" method="GET" role="search" @class([
        'mt-2 md:mt-0 grid gap-3',
        'card p-5 md:grid-cols-6' => ! $compact,
        'max-md:card max-md:p-4 md:flex md:flex-wrap md:items-end' => $compact,
        'max-md:hidden' => ! $active,
    ])>
        <div @class(['md:col-span-2' => ! $compact, 'md:flex-1 md:min-w-[16rem]' => $compact])>
            <label @class(['label', 'sr-only' => $compact]) for="f-q">Cari judul atau kode proyek</label>
            <div class="relative">
                @if ($compact)<x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" />@endif
                <input id="f-q" name="q" value="{{ $filters['q'] ?? '' }}" @class(['input', 'pl-11' => $compact]) maxlength="100" @if ($compact) placeholder="Cari judul atau kode proyek" @endif>
            </div>
        </div>
        <div @class(['md:w-52' => $compact])>
            <label @class(['label', 'sr-only' => $compact]) for="f-status">Status</label>
            <select id="f-status" name="status" class="input">
                <option value="">{{ $compact ? 'Semua status' : 'Semua' }}</option>
                @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ \App\Support\Ui::statusLabel($s) }}</option>@endforeach
            </select>
        </div>
        <div @class(['md:w-44' => $compact])>
            <label @class(['label', 'md:text-xs md:font-medium md:text-ink-400 md:mb-1 md:pl-4' => $compact]) for="f-from">Diunggah dari</label>
            <input id="f-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="input">
        </div>
        <div @class(['md:w-44' => $compact])>
            <label @class(['label', 'md:text-xs md:font-medium md:text-ink-400 md:mb-1 md:pl-4' => $compact]) for="f-to">Sampai</label>
            <input id="f-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="input">
        </div>
        {{ $slot }}
        <div @class(['flex flex-wrap items-end gap-2', 'md:col-end-7 md:justify-end' => ! $compact])>
            @if ($active)<a href="{{ url()->current() }}" class="btn-secondary">Reset</a>@endif
            <button class="btn-primary"><x-icon name="search" class="h-4 w-4" />Terapkan</button>
        </div>
        @if ($errors->any())
            <div class="md:col-span-6 md:basis-full text-sm text-red-700" role="alert">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif
    </form>
</div>
