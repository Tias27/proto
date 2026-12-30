{{--
    Tabel laporan UI v2 (Dashboard dan halaman Laporan pentester, DESIGN 19.2 dan 19.5).
    Mode ringkas: status dikelompokkan, hasil berupa bilah + kalimat singkat, waktu relatif.
    Mode lengkap: label status resmi, ringkasan hasil lengkap (MAJOR/MINOR/PASS), tanggal persis.
    Setiap baris membawa data-group untuk filter tab status (motion.js).
--}}
@php
    use App\Support\Display;
    use App\Support\Ui;
    $simple = Ui::simple();
    $summaries = $summaries ?? [];
@endphp
<div class="-mx-1 overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr class="text-left text-xs text-ink-400">
                <th scope="col" class="px-1 py-2 font-medium">Laporan</th>
                <th scope="col" class="px-3 py-2 font-medium">Status</th>
                <th scope="col" class="hidden px-3 py-2 font-medium md:table-cell">Hasil</th>
                <th scope="col" class="hidden px-1 py-2 text-right font-medium sm:table-cell">Diperbarui</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($reports as $r)
                @php
                    $g = Ui::statusGroup($r->status);
                    $s = $summaries[$r->currentRevision?->latestCompletedRun?->id ?? 0] ?? null;
                    $fileName = $r->currentRevision?->file?->original_name;
                    $ext = $fileName ? mb_strtoupper(pathinfo($fileName, PATHINFO_EXTENSION)) : '';
                    $when = $simple ? Display::ago($r->updated_at) : null;
                @endphp
                <tr class="relative border-t border-ink-900/[0.05] transition-colors hover:bg-canvas/50" data-group="{{ $g }}">
                    <td class="px-1 py-3">
                        <div class="flex items-center gap-3">
                            <span @class(['hidden h-10 w-[38px] shrink-0 place-items-end justify-center rounded-lg pb-1.5 text-[9px] font-bold tracking-wide text-white sm:grid', 'bg-[#E5484D]' => $ext === 'PDF', 'bg-[#3E63DD]' => $ext !== 'PDF']) aria-hidden="true">{{ $ext ?: 'DOC' }}</span>
                            <div class="min-w-0">
                                <a href="{{ route('reports.show', $r) }}" class="stretched block break-words font-medium text-ink-950 sm:truncate">{{ $r->project_name }}</a>
                                <p class="text-xs text-ink-400">{{ $r->project_code }}, revisi {{ $r->latest_revision_no }}<span class="sm:hidden">, @if ($simple){{ $when }}@else @dt($r->updated_at)@endif</span></p>
                            </div>
                        </div>
                    </td>
                    <td class="px-3 py-3">
                        <span class="pill {{ Ui::GROUP_PILLS[$g] }}"><span @class(['pill-dot', 'ping-ink' => $g === 'proc'])></span>{{ $simple ? Ui::GROUP_LABELS[$g] : $r->statusLabelFor(auth()->user()) }}</span>
                    </td>
                    <td class="hidden px-3 py-3 md:table-cell">
                        @if ($g === 'proc')
                            <span class="flex items-center gap-2.5 text-[13px] text-ink-500"><span class="shimmer"></span>Sedang dibaca sistem</span>
                        @elseif ($simple && $s && (int) $s->total > 0)
                            @php $fix = (int) $s->major + (int) $s->minor; $rowIndex = $loop->index; @endphp
                            <span class="flex items-center gap-2.5 text-[13px] text-ink-500">
                                <span class="flex h-1.5 w-[70px] shrink-0 gap-0.5" aria-hidden="true">
                                    @foreach (['major' => 'bg-red-500', 'minor' => 'bg-amber-400', 'pass' => 'bg-emerald-500'] as $k => $color)
                                        @if ((int) $s->{$k})<span class="bar-grow block rounded-sm {{ $color }}" style="flex: {{ (int) $s->{$k} }}; --d:{{ 6 + $rowIndex }}"></span>@endif
                                    @endforeach
                                </span>
                                {{ $fix ? $fix.' perlu diperbaiki' : 'Semua sesuai' }}{{ $fix && (int) $s->pass ? ', '.(int) $s->pass.' sesuai' : '' }}
                            </span>
                        @else
                            @include('reports.partials.summary-inline', ['s' => $s, 'layout' => 'row'])
                        @endif
                    </td>
                    <td class="hidden whitespace-nowrap px-1 py-3 text-right text-[13px] text-ink-500 sm:table-cell">
                        @if ($simple)
                            <span title="@dt($r->updated_at)">{{ $when }}</span>
                        @else
                            @dt($r->updated_at)
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
