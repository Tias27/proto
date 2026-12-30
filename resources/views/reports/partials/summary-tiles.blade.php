{{--
    Ringkasan hasil validasi (PRD 15.2, DESIGN 19.4): total finding, MAJOR, MINOR, PASS, perlu review manusia.
    Bilah proporsi di atas, angka di bawah dengan garis pemisah tipis; warna selalu disertai teks.
--}}
@php
    use App\Enums\FindingClass as FC;
    use App\Support\Ui;
    $total = (int) $total; $major = (int) $major; $minor = (int) $minor; $pass = (int) $pass; $flagged = (int) $flagged;
    $sum = max(1, $major + $minor + $pass);
@endphp
<div>
    @if ($major + $minor + $pass > 0)
        <div class="flex h-2 gap-0.5 overflow-hidden rounded-full" aria-hidden="true">
            @foreach ([[$major, 'bg-red-500'], [$minor, 'bg-amber-400'], [$pass, 'bg-emerald-500']] as [$n, $c])
                @if ($n)<span class="{{ $c }} first:rounded-l-full last:rounded-r-full" style="width: {{ round($n / $sum * 100, 2) }}%"></span>@endif
            @endforeach
        </div>
    @endif
    <dl class="mt-4 grid grid-cols-2 gap-y-4 sm:grid-cols-5">
        @foreach ([
            ['Finding', $total, null],
            [Ui::classLabel(FC::Major), $major, 'bg-red-500'],
            [Ui::classLabel(FC::Minor), $minor, 'bg-amber-400'],
            [Ui::classLabel(FC::Pass), $pass, 'bg-emerald-500'],
            [Ui::reviewLabel(), $flagged, 'eye'],
        ] as [$label, $n, $mark])
            <div class="sm:border-l sm:border-ink-900/[0.07] sm:pl-5 sm:first:border-0 sm:first:pl-0">
                <dt class="flex items-center gap-1.5 !text-xs !font-medium !text-ink-500">
                    @if ($mark === 'eye')<x-icon name="eye" class="h-3.5 w-3.5 text-sky-600" />@elseif ($mark)<span class="h-1.5 w-1.5 rounded-full {{ $mark }}" aria-hidden="true"></span>@endif
                    {{ $label }}
                </dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums text-ink-950">{{ $n }}</dd>
            </div>
        @endforeach
    </dl>
</div>
