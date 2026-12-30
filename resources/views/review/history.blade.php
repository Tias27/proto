<x-app-layout title="Riwayat Review">
    {{-- Riwayat review (DESIGN 18, FR-RVW-07): laporan yang pernah diklaim reviewer ini. --}}
    <x-page-header title="Riwayat review" subtitle="Laporan yang pernah Anda klaim." />

    <x-report-filters :filters="$filters" :statuses="$statuses" />

    <section class="card">
        @if ($reports->isEmpty())
            <x-empty-state :title="\App\Support\ReportFilters::active($filters) ? 'Tidak ada laporan yang cocok dengan filter.' : 'Belum ada laporan yang pernah Anda klaim.'" icon="history" />
        @else
            @include('reports.partials.list', ['reports' => $reports, 'summaries' => $summaries, 'showOwner' => true])
            @if ($reports->hasPages())<div class="px-5 py-3 border-t border-ink-100">{{ $reports->links() }}</div>@endif
        @endif
    </section>
</x-app-layout>
