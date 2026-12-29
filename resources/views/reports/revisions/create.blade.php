<x-app-layout title="Unggah Revisi">
    {{-- Upload Laporan mode revisi (DESIGN 19.3, FR-UPL-05) --}}
    <x-page-header :title="'Unggah revisi: '.$report->project_name" subtitle="Revisi baru mendapat nomor berikutnya dan terhubung ke revisi sebelumnya. Revisi lama tidak berubah." />
    <div class="max-w-3xl space-y-4">
        <x-warning-banner :title="'Laporan '.$report->statusLabelFor(auth()->user())">
            @if ($returnNotes->isNotEmpty())
                <ul class="mt-1 space-y-2">
                    @foreach ($returnNotes as $n)
                        <li><span class="font-medium">{{ $n->author?->name }}</span> · @dt($n->created_at)<p class="whitespace-pre-line">{{ $n->body }}</p></li>
                    @endforeach
                </ul>
            @else
                Lihat catatan perbaikan per finding pada <a href="{{ route('reports.revisions.show', [$report, $report->current_revision_id]) }}" class="link">hasil revisi {{ $report->latest_revision_no }}</a>.
            @endif
        </x-warning-banner>
        @include('reports.partials.upload-form', ['report' => $report])
    </div>
</x-app-layout>
