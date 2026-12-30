{{-- Ringkasan hasil (PRD 15.2): bilah proporsi + kalimat singkat; warna selalu disertai teks (NFR-10). --}}
@if ($s && (int) $s->total > 0)
    @php
        $t = (int) $s->total;
        $parts = array_filter(['major' => (int) $s->major, 'minor' => (int) $s->minor, 'pass' => (int) $s->pass]);
        $plain = \App\Support\Ui::simple();
        $words = $plain ? ['major' => 'perbaikan besar', 'minor' => 'perbaikan kecil', 'pass' => 'sesuai'] : ['major' => 'MAJOR', 'minor' => 'MINOR', 'pass' => 'PASS'];
        $flagWord = \App\Support\Ui::review() ? ($plain ? 'dicek reviewer' : 'perlu review') : ($plain ? 'dicek ulang' : 'perlu dicek manual');
        $row = ($layout ?? 'stack') === 'row'; // 'row': bilah dan kalimat berdampingan
    @endphp
    <span @class(['min-w-[9rem]', 'flex flex-wrap items-center gap-x-3 gap-y-1' => $row, 'block' => ! $row])>
        <span @class(['flex h-1.5 overflow-hidden rounded-full bg-ink-100', 'w-20 shrink-0' => $row, 'w-full max-w-[10rem]' => ! $row]) aria-hidden="true">
            @foreach (['major' => 'bg-red-500', 'minor' => 'bg-amber-400', 'pass' => 'bg-emerald-500'] as $k => $c)
                @if ($parts[$k] ?? 0)<span class="{{ $c }}" style="width: {{ round($parts[$k] / $t * 100, 2) }}%"></span>@endif
            @endforeach
        </span>
        <span @class(['block text-xs text-ink-600', 'mt-1.5' => ! $row])>
            @foreach ($parts as $k => $n)<span class="font-bold {{ ['major' => 'text-red-700', 'minor' => 'text-amber-800', 'pass' => 'text-emerald-700'][$k] }}">{{ $n }} {{ $words[$k] }}</span>{{ $loop->last ? '' : ', ' }}@endforeach{!! (int) $s->flagged ? '<span class="text-sky-800">, '.(int) $s->flagged.' '.$flagWord.'</span>' : '' !!}
        </span>
    </span>
@else
    <span class="text-xs text-ink-400">Belum ada hasil</span>
@endif
