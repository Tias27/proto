{{-- Antrean reviewer (DESIGN 19.6): judul proyek, pengunggah, waktu masuk antrean, jumlah MINOR, penanda review manusia. --}}
@php
    $flagged = $flagged ?? [];
    // Halaman detail review dibuat pada tahap review; sebelum itu tautan menuju detail laporan.
    $detailRoute = Route::has('review.show') ? 'review.show' : 'reports.show';
@endphp
<div class="hidden md:block table-wrap">
    <table class="table">
        <thead><tr>
            <th scope="col">Proyek</th><th scope="col">Pengunggah</th><th scope="col">Status</th>
            <th scope="col">Masuk antrean</th><th scope="col">MINOR</th><th scope="col">MAJOR</th><th scope="col">Review manusia</th><th scope="col"><span class="sr-only">Aksi</span></th>
        </tr></thead>
        <tbody class="divide-y divide-slate-100 bg-white">
        @foreach ($reports as $r)
            @php $f = $flagged[$r->currentRevision?->latestCompletedRun?->id ?? 0] ?? null; @endphp
            <tr>
                <td><a class="link font-medium" href="{{ route($detailRoute, $r) }}">{{ $r->project_name }}</a>
                    <div class="text-xs text-slate-600">{{ $r->project_code }} · Revisi {{ $r->latest_revision_no }}</div></td>
                <td>{{ $r->owner?->name }}</td>
                <td class="space-y-1"><x-status-badge :report="$r" />
                    @if ($r->isReturnedByAi() || $r->isAiReturnUnderReview())<div><span class="badge text-red-700 bg-white ring-red-200">Dikembalikan AI</span></div>@endif
                    @if ($r->claimer)<div class="text-xs text-slate-600">Diklaim {{ $r->claimer->name }}</div>@endif</td>
                <td class="whitespace-nowrap">@dt($r->status_changed_at)</td>
                <td class="tabular-nums">{{ (int) ($f->minor ?? 0) }}</td>
                <td class="tabular-nums">{{ (int) ($f->major ?? 0) }}</td>
                <td>@if ((int) ($f->flagged ?? 0))<x-review-flag /> <span class="tabular-nums">{{ (int) $f->flagged }}</span>@else<span class="text-slate-500">-</span>@endif</td>
                <td><a href="{{ route($detailRoute, $r) }}" class="btn-secondary btn-sm">Buka</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<ul class="md:hidden divide-y divide-slate-100">
    @foreach ($reports as $r)
        @php $f = $flagged[$r->currentRevision?->latestCompletedRun?->id ?? 0] ?? null; @endphp
        <li class="p-4 space-y-2">
            <div class="flex items-start justify-between gap-2">
                <a class="link font-medium" href="{{ route($detailRoute, $r) }}">{{ $r->project_name }}</a>
                <x-status-badge :report="$r" />
            </div>
            <p class="text-xs text-slate-600">{{ $r->owner?->name }} · @dt($r->status_changed_at)</p>
            <p class="text-xs flex flex-wrap gap-2">
                @if ($r->isReturnedByAi() || $r->isAiReturnUnderReview())<span class="badge text-red-700 bg-white ring-red-200">Dikembalikan AI</span>@endif
                <span>MINOR {{ (int) ($f->minor ?? 0) }}</span><span>MAJOR {{ (int) ($f->major ?? 0) }}</span>
                @if ((int) ($f->flagged ?? 0))<x-review-flag />@endif
            </p>
        </li>
    @endforeach
</ul>
