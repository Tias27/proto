{{-- Ringkasan hasil (PRD 15.2): bilah proporsi + kalimat singkat; warna selalu disertai teks (NFR-10). --}}
@if ($s && (int) $s->total > 0)
    @php
        $t = (int) $s->total;
        $parts = array_filter(['major' => (int) $s->major, 'minor' => (int) $s->minor, 'pass' => (int) $s->pass]);
        $words = ['major' => 'MAJOR', 'minor' => 'MINOR', 'pass' => 'PASS'];
    @endphp
    <span class="block min-w-[9rem]">
        <span class="flex h-1.5 w-full max-w-[10rem] overflow-hidden rounded-full bg-ink-100" aria-hidden="true">
            @foreach (['major' => 'bg-red-500', 'minor' => 'bg-amber-400', 'pass' => 'bg-emerald-500'] as $k => $c)
                @if ($parts[$k] ?? 0)<span class="{{ $c }}" style="width: {{ round($parts[$k] / $t * 100, 2) }}%"></span>@endif
            @endforeach
        </span>
        <span class="mt-1.5 block text-xs text-ink-600">
            @foreach ($parts as $k => $n)<span class="font-bold {{ ['major' => 'text-red-700', 'minor' => 'text-amber-800', 'pass' => 'text-emerald-700'][$k] }}">{{ $n }} {{ $words[$k] }}</span>{{ $loop->last ? '' : ', ' }}@endforeach{!! (int) $s->flagged ? '<span class="text-sky-800">, '.(int) $s->flagged.' perlu review</span>' : '' !!}
        </span>
    </span>
@else
    <span class="text-xs text-ink-400">Belum ada hasil</span>
@endif
