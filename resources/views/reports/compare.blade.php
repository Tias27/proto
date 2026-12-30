<x-app-layout :title="'Perbandingan revisi · '.$report->project_name">
    {{-- Perbandingan dua revisi (DESIGN 19.13, FR-REV-02): finding ditambah, dihapus, diubah, dan perbedaan per field. --}}
    @php
        $states = [
            'changed' => ['Diubah', 'text-sky-800 bg-sky-50 ring-sky-200', 'pencil'],
            'added' => ['Ditambah', 'text-emerald-800 bg-emerald-50 ring-emerald-200', 'plus'],
            'removed' => ['Dihapus', 'text-red-700 bg-red-50 ring-red-200', 'x-mark'],
            'same' => ['Tidak berubah', 'text-ink-700 bg-ink-50 ring-ink-200', 'check'],
        ];
        $revLabel = fn ($r) => 'Revisi '.$r->revision_no.', '.\App\Support\Display::datetime($r->created_at, 'd M Y');
        $title = fn ($item) => ($item['after'] ?? $item['before'])->title ?: 'Finding tanpa judul';
        $items = collect($result['items'] ?? []);
        $shown = $items->where('state', '!=', 'same');
        $same = $items->where('state', 'same');
    @endphp

    <a href="{{ route('reports.show', $report) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-ink-500 hover:text-brand-700">
        <x-icon name="chevron" class="h-4 w-4 rotate-180" />{{ $report->project_name }}
    </a>

    <section class="card enter mb-6 p-5 sm:p-7">
        <h1 class="text-2xl font-bold leading-tight text-ink-950 sm:text-[1.75rem]">Perbandingan revisi</h1>
        <p class="mt-1 text-sm text-ink-500">Finding yang berubah antara dua revisi: judul, deskripsi, severity, CVSS, dan hasil pemeriksaan.</p>

        @if ($revisions->count() < 2)
            <p class="mt-6 rounded-xl bg-canvas/70 px-4 py-6 text-center text-sm text-ink-600">Perbandingan belum tersedia karena laporan ini baru punya satu revisi.</p>
        @else
            <form method="GET" action="{{ route('reports.compare', $report) }}" class="mt-6 grid gap-3 sm:grid-cols-[1fr_auto_1fr_auto] sm:items-end">
                <div>
                    <label for="cmp-from" class="label">Revisi asal</label>
                    <select id="cmp-from" name="from" class="input">
                        @foreach ($revisions as $r)<option value="{{ $r->id }}" @selected($r->id === $from->id)>{{ $revLabel($r) }}</option>@endforeach
                    </select>
                </div>
                <x-icon name="chevron" class="mb-3 hidden h-4 w-4 text-ink-400 sm:block" />
                <div>
                    <label for="cmp-to" class="label">Revisi tujuan</label>
                    <select id="cmp-to" name="to" class="input">
                        @foreach ($revisions as $r)<option value="{{ $r->id }}" @selected($r->id === $to->id)>{{ $revLabel($r) }}</option>@endforeach
                    </select>
                </div>
                <button type="submit" class="btn-primary"><x-icon name="compare" class="h-4 w-4" />Bandingkan</button>
            </form>

            @if (! $result)
                <p class="mt-5 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">Pilih dua revisi yang berbeda.</p>
            @else
                @php $c = $result['counts']; @endphp
                <ul class="mt-6 flex flex-wrap gap-2" aria-label="Ringkasan perubahan">
                    @if ($c['improved'])
                        <li class="badge text-emerald-800 bg-emerald-50 ring-emerald-200"><x-icon name="check" class="h-3.5 w-3.5" />{{ $c['improved'] }} finding hasilnya membaik</li>
                    @endif
                    @foreach ($states as $key => [$label, $cls, $icon])
                        <li class="badge {{ $cls }}"><x-icon :name="$icon" class="h-3.5 w-3.5" />{{ $c[$key] }} {{ mb_strtolower($label) }}</li>
                    @endforeach
                </ul>
            @endif
        @endif
    </section>

    @if ($result)
        @if ($shown->isEmpty())
            <section class="card p-6 text-center text-sm text-ink-600">Tidak ada finding yang berubah antara revisi {{ $from->revision_no }} dan revisi {{ $to->revision_no }}.</section>
        @endif

        <div class="space-y-4">
            @foreach ($shown as $item)
                @php [$label, $cls, $icon] = $states[$item['state']]; @endphp
                <article class="card p-5 sm:p-6" aria-label="{{ $label }}: {{ $title($item) }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <span class="badge {{ $cls }}"><x-icon :name="$icon" class="h-3.5 w-3.5" />{{ $label }}</span>
                            <h2 class="mt-2 break-words text-base font-semibold text-ink-950">{{ $title($item) }}</h2>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Hasil pemeriksaan">
                            @foreach (array_filter([$item['before'] ? $item['classBefore'] ?? false : null, $item['after'] ? $item['classAfter'] ?? false : null], fn ($v) => $v !== null) as $cls)
                                @if (! $loop->first)
                                    <x-icon name="chevron" class="h-4 w-4 text-ink-400" /><span class="sr-only">menjadi</span>
                                @endif
                                @if ($cls)
                                    <x-class-badge :value="$cls" />
                                @else
                                    <span class="text-xs text-ink-500">Belum diperiksa</span>
                                @endif
                            @endforeach
                            @if ($item['trend'])
                                <span @class(['text-xs font-semibold', 'text-emerald-700' => $item['trend'] === 'better', 'text-red-700' => $item['trend'] === 'worse'])>{{ $item['trend'] === 'better' ? 'Membaik' : 'Memburuk' }}</span>
                            @endif
                        </div>
                    </div>

                    @if ($item['state'] === 'changed')
                        <dl class="mt-4 divide-y divide-ink-900/[0.06] border-t border-ink-900/[0.06]">
                            @foreach ($item['fields'] as $key => $field)
                                @continue($key === 'class')
                                <div class="py-3">
                                    <dt class="text-sm font-semibold text-ink-900">{{ $field['label'] }}</dt>
                                    <dd class="mt-2 grid gap-2 md:grid-cols-2">
                                        <div class="rounded-xl bg-red-50/60 p-3">
                                            <p class="text-xs font-semibold text-red-800">Revisi {{ $from->revision_no }}</p>
                                            <p class="mt-1 break-words text-sm leading-relaxed text-ink-800">
                                                @if ($field['diff'])
                                                    @include('reports.partials.diff-text', ['ops' => $field['diff'], 'side' => 'del'])
                                                @else
                                                    {{ $field['before'] !== '' ? $field['before'] : '(kosong)' }}
                                                @endif
                                            </p>
                                        </div>
                                        <div class="rounded-xl bg-emerald-50/60 p-3">
                                            <p class="text-xs font-semibold text-emerald-800">Revisi {{ $to->revision_no }}</p>
                                            <p class="mt-1 break-words text-sm leading-relaxed text-ink-800">
                                                @if ($field['diff'])
                                                    @include('reports.partials.diff-text', ['ops' => $field['diff'], 'side' => 'add'])
                                                @else
                                                    {{ $field['after'] !== '' ? $field['after'] : '(kosong)' }}
                                                @endif
                                            </p>
                                        </div>
                                    </dd>
                                </div>
                            @endforeach
                            @if (array_keys($item['fields']) === ['class'])
                                <p class="pt-3 text-sm text-ink-600">Isi finding tidak berubah, tetapi hasil pemeriksaannya berbeda.</p>
                            @endif
                        </dl>
                    @else
                        @php $f = $item['after'] ?? $item['before']; @endphp
                        <p class="mt-3 text-sm text-ink-600">
                            {{ $item['state'] === 'added' ? 'Finding baru di revisi '.$to->revision_no.'.' : 'Finding ini tidak ada lagi di revisi '.$to->revision_no.'.' }}
                            @if ($f->severity) Severity {{ $f->severity }}.@endif
                            @if ($f->cvss_score !== null || $f->cvss_score_raw) CVSS {{ $f->cvss_score ?? $f->cvss_score_raw }}.@endif
                        </p>
                    @endif
                </article>
            @endforeach
        </div>

        @if ($same->isNotEmpty())
            <details class="card mt-4 p-5 sm:p-6">
                <summary class="cursor-pointer text-sm font-semibold text-ink-900">{{ $same->count() }} finding tidak berubah</summary>
                <ul class="mt-3 space-y-1.5 text-sm text-ink-700">
                    @foreach ($same as $item)
                        <li class="flex flex-wrap items-center gap-2">
                            <span class="break-words">{{ $title($item) }}</span>
                            @if ($item['classAfter'])
                                <x-class-badge :value="$item['classAfter']" />
                            @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endif
</x-app-layout>
