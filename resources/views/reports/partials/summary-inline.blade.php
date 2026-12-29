@if ($s)
    <span class="inline-flex flex-wrap gap-x-2 gap-y-1">
        <span class="text-emerald-700">PASS {{ (int) $s->pass }}</span>
        <span class="text-amber-800">MINOR {{ (int) $s->minor }}</span>
        <span class="text-red-700">MAJOR {{ (int) $s->major }}</span>
        @if ((int) $s->flagged)<span class="text-sky-800">Review manusia {{ (int) $s->flagged }}</span>@endif
    </span>
@else
    <span class="text-slate-500">Belum ada hasil</span>
@endif
