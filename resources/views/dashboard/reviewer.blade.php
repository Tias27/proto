<x-app-layout title="Dashboard">
    {{-- Dashboard PM/Reviewer (DESIGN 19.6) --}}
    <x-page-header title="Dashboard" subtitle="Antrean laporan yang sudah diteruskan sistem.">
        @if (Route::has('review.index'))<a href="{{ route('review.index') }}" class="btn-primary"><x-icon name="queue" class="h-4 w-4" />Buka antrean</a>@endif
    </x-page-header>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
        <x-stat-card label="Menunggu review" :value="$counts['PENDING_REVIEW'] ?? 0" icon="queue" tone="sky" />
        <x-stat-card label="Sedang direview" :value="$counts['IN_REVIEW'] ?? 0" icon="user" tone="indigo" />
        <x-stat-card label="Disetujui bulan ini" :value="$approvedThisMonth" icon="check-double" tone="emerald" />
        <x-stat-card label="Klaim saya" :value="$mine" icon="user" />
    </div>
    <section class="card">
        <h2 class="px-4 py-3 border-b border-slate-200 text-sm font-semibold">Antrean</h2>
        @if ($queue->isEmpty())
            <x-empty-state title="Antrean kosong saat ini." icon="queue" />
        @else
            @include('review.partials.queue-table', ['reports' => $queue, 'flagged' => $flagged])
        @endif
    </section>
</x-app-layout>
