<x-app-layout title="Laporan">
    {{-- Riwayat Laporan (DESIGN 19.5) --}}
    <x-slot:heading>
        <p class="truncate text-[13px] text-ink-500">Seluruh laporan dan revisi milik Anda</p>
        <h1 class="truncate text-xl font-semibold leading-tight text-ink-950 sm:text-[26px]">Laporan</h1>
    </x-slot:heading>
    <x-slot:actions>
        <a href="{{ route('reports.create') }}" class="btn-primary !px-3 sm:!px-4" aria-label="Unggah laporan"><x-icon name="plus" class="h-4 w-4" /><span class="hidden sm:inline">Unggah laporan</span></a>
    </x-slot:actions>

    <x-report-filters :filters="$filters" :statuses="$statuses" compact />

    <section>
        @if ($reports->isEmpty())
            <div class="card">
            @if (\App\Support\ReportFilters::active($filters))
                <x-empty-state title="Tidak ada laporan yang cocok dengan filter." icon="search" />
            @else
                <x-empty-state title="Belum ada laporan." description="Unggah laporan pertama Anda untuk memulai.">
                    <a href="{{ route('reports.create') }}" class="btn-primary">Unggah laporan</a>
                </x-empty-state>
            @endif
            </div>
        @else
            <div class="card in px-5 pb-2 pt-3 sm:px-6" style="--d:1">
                @include('reports.partials.report-table', ['reports' => $reports, 'summaries' => $summaries])
                @if ($reports->hasPages())<div class="-mx-5 border-t border-ink-900/[0.06] px-5 py-3 sm:-mx-6 sm:px-6">{{ $reports->links() }}</div>@endif
            </div>
        @endif
    </section>
</x-app-layout>
