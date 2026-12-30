<x-app-layout title="Log Aktivitas">
    {{-- Log aktivitas (DESIGN 19.12, FR-ADM-02, FR-AUD-02). Hanya baca: tidak ada aksi ubah atau hapus (FR-AUD-01). --}}
    @php
        $A = \App\Support\AuditView::class;
        $json = fn ($v) => $v ? json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $active = (bool) array_filter($filters, fn ($v) => $v !== null && $v !== '');
    @endphp

    <x-page-header title="Log Aktivitas" subtitle="Siapa melakukan apa dan kapan. Log hanya dapat dibaca, tidak dapat diubah atau dihapus." />

    <form method="GET" class="card mb-4 grid gap-3 p-5 md:grid-cols-2 xl:grid-cols-5" role="search" aria-label="Filter log aktivitas">
        <div>
            <label class="label" for="f-actor">Pengguna</label>
            <select id="f-actor" name="actor" class="input" data-autosubmit>
                <option value="">Semua</option>
                <option value="system" @selected(($filters['actor'] ?? '') === 'system')>Sistem (tanpa pengguna)</option>
                @foreach ($users as $u)<option value="{{ $u->id }}" @selected(($filters['actor'] ?? '') === (string) $u->id)>{{ $u->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="label" for="f-action">Aksi</label>
            <select id="f-action" name="action" class="input" data-autosubmit>
                <option value="">Semua</option>
                @foreach ($actions as $a)<option value="{{ $a }}" @selected(($filters['action'] ?? '') === $a)>{{ $A::label($a) }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="label" for="f-from">Dari tanggal</label>
            <input id="f-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="input">
        </div>
        <div>
            <label class="label" for="f-to">Sampai tanggal</label>
            <input id="f-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="input">
            @error('to')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="f-report">Laporan</label>
            <input id="f-report" name="report" value="{{ $filters['report'] ?? '' }}" class="input" placeholder="ID, kode, atau nama proyek">
        </div>
        <div class="flex flex-wrap gap-2 md:col-span-2 xl:col-span-5">
            <button type="submit" class="btn-primary">Terapkan filter</button>
            @if ($active)<a href="{{ route('admin.audit.index') }}" class="btn-secondary">Hapus filter</a>@endif
        </div>
    </form>

    <section class="card">
        @if ($logs->isEmpty())
            <x-empty-state title="Tidak ada aktivitas yang cocok dengan filter." icon="list" />
        @else
            <ul class="divide-y divide-ink-100">
                @foreach ($logs as $log)
                    @php
                        $summary = $A::summary($log);
                        $before = $json($log->before);
                        $after = $json($log->after);
                    @endphp
                    <li class="px-5 py-4">
                        <div class="grid gap-x-4 gap-y-1 md:grid-cols-[10rem_12rem_minmax(0,1fr)]">
                            <p class="whitespace-nowrap text-sm text-ink-600">@dt($log->created_at)</p>
                            <p class="min-w-0 truncate text-sm font-semibold text-ink-900" title="{{ $log->actor?->email }}">{{ $log->actor?->name ?? 'Sistem' }}</p>
                            <div class="min-w-0">
                                <p class="text-sm">
                                    <span class="font-semibold text-ink-950">{{ $A::label($log->action) }}</span>
                                    <span class="ml-1 font-mono text-xs text-ink-400">{{ $log->action }}</span>
                                </p>
                                <p class="mt-0.5 text-sm text-ink-600">
                                    {{ $A::subject($log) }}
                                    @if ($log->report_id)
                                        · <a href="{{ route('reports.show', $log->report_id) }}" class="font-medium text-brand-700 hover:underline">{{ $reports[$log->report_id] ?? 'Laporan #'.$log->report_id }}</a>
                                    @endif
                                    @if ($summary !== '') · <span class="break-words">{{ $summary }}</span>@endif
                                </p>
                                @if ($before || $after || $log->ip)
                                    <details class="mt-2 text-sm">
                                        <summary class="cursor-pointer font-medium text-brand-700">Rincian</summary>
                                        <div class="mt-2 grid gap-2 md:grid-cols-2">
                                            <div>
                                                <p class="text-xs font-semibold text-ink-500">Sebelum</p>
                                                <pre class="mt-1 max-h-72 overflow-auto whitespace-pre-wrap break-words rounded-lg bg-ink-50 p-3 text-xs text-ink-800">{{ $before ?? '-' }}</pre>
                                            </div>
                                            <div>
                                                <p class="text-xs font-semibold text-ink-500">Sesudah</p>
                                                <pre class="mt-1 max-h-72 overflow-auto whitespace-pre-wrap break-words rounded-lg bg-ink-50 p-3 text-xs text-ink-800">{{ $after ?? '-' }}</pre>
                                            </div>
                                        </div>
                                        <p class="mt-2 break-all text-xs text-ink-500">IP {{ $log->ip ?? '-' }}@if ($log->user_agent) · {{ $log->user_agent }}@endif</p>
                                    </details>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="border-t border-ink-100 px-5 py-3">{{ $logs->links() }}</div>
        @endif
    </section>
</x-app-layout>
