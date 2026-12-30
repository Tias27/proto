<x-app-layout title="Laporan">
    <x-page-header title="Semua laporan" subtitle="Pantau pemrosesan seluruh laporan." />

    <x-report-filters :filters="$filters" :statuses="$statuses">
        <div class="md:col-span-2">
            <label class="label" for="f-owner">Pengunggah</label>
            <select id="f-owner" name="owner" class="input">
                <option value="">Semua</option>
                @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) ($filters['owner'] ?? '') === (string) $o->id)>{{ $o->name }}</option>@endforeach
            </select>
        </div>
    </x-report-filters>

    <section class="card">
        @if ($reports->isEmpty())
            <x-empty-state :title="\App\Support\ReportFilters::active($filters) ? 'Tidak ada laporan yang cocok dengan filter.' : 'Belum ada laporan.'" />
        @else
            @include('reports.partials.list', ['reports' => $reports, 'summaries' => $summaries, 'showOwner' => true])
            @if ($reports->hasPages())<div class="px-5 py-3 border-t border-ink-100">{{ $reports->links() }}</div>@endif
        @endif
    </section>
</x-app-layout>
