@props(['filters' => [], 'statuses' => []])
{{-- Filter daftar laporan (DESIGN 19.5): status, rentang tanggal, pencarian. Panel dapat dibuka di mobile. --}}
@php $active = \App\Support\ReportFilters::active($filters); @endphp
<div class="mb-4">
    <button type="button" class="btn-secondary md:hidden w-full justify-center" data-toggle="#report-filters" data-toggle-class="max-md:hidden" aria-controls="report-filters" aria-expanded="{{ $active ? 'true' : 'false' }}">
        <x-icon name="search" class="h-4 w-4" />Filter{{ $active ? ' (aktif)' : '' }}
    </button>
    <form id="report-filters" method="GET" role="search" class="card p-5 mt-2 md:mt-0 grid gap-3 md:grid-cols-6 {{ $active ? '' : 'max-md:hidden' }}">
        <div class="md:col-span-2">
            <label class="label" for="f-q">Cari judul atau kode proyek</label>
            <input id="f-q" name="q" value="{{ $filters['q'] ?? '' }}" class="input" maxlength="100">
        </div>
        <div>
            <label class="label" for="f-status">Status</label>
            <select id="f-status" name="status" class="input">
                <option value="">Semua</option>
                @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="label" for="f-from">Diunggah dari</label>
            <input id="f-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="input">
        </div>
        <div>
            <label class="label" for="f-to">Sampai</label>
            <input id="f-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="input">
        </div>
        {{ $slot }}
        <div class="flex flex-wrap items-end gap-2 md:col-end-7 md:justify-end">
            @if ($active)<a href="{{ url()->current() }}" class="btn-secondary">Reset</a>@endif
            <button class="btn-primary"><x-icon name="search" class="h-4 w-4" />Terapkan</button>
        </div>
        @if ($errors->any())
            <div class="md:col-span-6 text-sm text-red-700" role="alert">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif
    </form>
</div>
