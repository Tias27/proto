<x-app-layout title="Antrean Review">
    {{-- Antrean review (DESIGN 19.6, FR-RVW-01) --}}
    <x-page-header title="Antrean review" subtitle="Laporan menunggu review, sedang direview, dan laporan yang dikembalikan AI." />

    <x-report-filters :filters="$filters" :statuses="$statuses">
        <div class="md:col-span-2">
            <label class="label" for="f-claim">Klaim</label>
            <select id="f-claim" name="claim" class="input">
                <option value="">Semua</option>
                <option value="mine" @selected(($filters['claim'] ?? '') === 'mine')>Klaim saya</option>
                <option value="unclaimed" @selected(($filters['claim'] ?? '') === 'unclaimed')>Belum diklaim</option>
            </select>
        </div>
    </x-report-filters>

    <section class="card">
        @if ($reports->isEmpty())
            <x-empty-state :title="\App\Support\ReportFilters::active($filters) ? 'Tidak ada laporan yang cocok dengan filter.' : 'Antrean kosong.'" icon="queue" />
        @else
            @include('review.partials.queue-table', ['reports' => $reports, 'flagged' => $flagged])
            @if ($reports->hasPages())<div class="px-5 py-3 border-t border-ink-100">{{ $reports->links() }}</div>@endif
        @endif
    </section>
</x-app-layout>
