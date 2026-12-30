{{-- DataTable (DESIGN 20): tabel di md ke atas, daftar kartu di bawah md. --}}
@php $summaries = $summaries ?? []; $showOwner = $showOwner ?? false; @endphp
<div class="hidden md:block table-wrap">
    <table class="table">
        <thead><tr>
            <th scope="col">Proyek</th>
            @if ($showOwner)<th scope="col">Pengunggah</th>@endif
            <th scope="col">Revisi</th><th scope="col">Status</th><th scope="col">Diperbarui</th><th scope="col">Hasil ringkas</th>
        </tr></thead>
        <tbody>
        @foreach ($reports as $r)
            @php $s = $summaries[$r->currentRevision?->latestCompletedRun?->id ?? 0] ?? null; @endphp
            <tr>
                <td class="min-w-[15rem]"><a href="{{ route('reports.show', $r) }}" class="font-bold text-ink-900 hover:text-brand-700">{{ $r->project_name }}</a>
                    <div class="text-xs text-ink-500">{{ $r->project_code }}</div></td>
                @if ($showOwner)<td>{{ $r->owner?->name }}</td>@endif
                <td class="tabular-nums">{{ $r->latest_revision_no }}</td>
                <td><x-status-badge :report="$r" /></td>
                <td class="whitespace-nowrap text-ink-700">@dt($r->updated_at)</td>
                <td class="text-xs">@include('reports.partials.summary-inline', ['s' => $s])</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<ul class="md:hidden divide-y divide-ink-100">
    @foreach ($reports as $r)
        @php $s = $summaries[$r->currentRevision?->latestCompletedRun?->id ?? 0] ?? null; @endphp
        <li class="p-4 space-y-2">
            <div class="flex items-start justify-between gap-2">
                <a href="{{ route('reports.show', $r) }}" class="font-bold text-ink-900 break-words">{{ $r->project_name }}</a>
                <x-status-badge :report="$r" />
            </div>
            <p class="text-xs text-ink-600">{{ $r->project_code }} · Revisi {{ $r->latest_revision_no }} · @dt($r->updated_at)@if ($showOwner) · {{ $r->owner?->name }}@endif</p>
            <div class="text-xs">@include('reports.partials.summary-inline', ['s' => $s])</div>
        </li>
    @endforeach
</ul>
