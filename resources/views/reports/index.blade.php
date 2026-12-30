<x-app-layout title="Laporan">
    {{-- Riwayat Laporan (DESIGN 19.5) --}}
    <x-page-header title="Laporan" subtitle="Seluruh laporan dan revisi milik Anda.">
        <a href="{{ route('reports.create') }}" class="btn-primary"><x-icon name="upload" class="h-4 w-4" />Unggah laporan</a>
    </x-page-header>

    <x-report-filters :filters="$filters" :statuses="$statuses" />

    <section class="card">
        @if ($reports->isEmpty())
            @if (\App\Support\ReportFilters::active($filters))
                <x-empty-state title="Tidak ada laporan yang cocok dengan filter." icon="search" />
            @else
                <x-empty-state title="Belum ada laporan." description="Unggah laporan pertama Anda untuk memulai.">
                    <a href="{{ route('reports.create') }}" class="btn-primary">Unggah laporan</a>
                </x-empty-state>
            @endif
        @else
            @include('reports.partials.list', ['reports' => $reports, 'summaries' => $summaries])
            @if ($reports->hasPages())<div class="px-5 py-3 border-t border-ink-100">{{ $reports->links() }}</div>@endif
        @endif
    </section>
</x-app-layout>
