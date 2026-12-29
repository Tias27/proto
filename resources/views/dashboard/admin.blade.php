<x-app-layout title="Dashboard">
    {{-- Dashboard Admin (DESIGN 19.8) --}}
    <x-page-header title="Dashboard" subtitle="Kesehatan sistem dan pekerjaan admin." />

    @php $toolsDown = collect($tools)->reject(fn ($t) => $t['ok']); @endphp
    @if ($toolsDown->isNotEmpty() || $recurringAiFailures >= 3)
        <div class="mb-4 rounded-md bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200" role="alert">
            <p class="font-semibold">Perlu perhatian</p>
            @if ($toolsDown->isNotEmpty())<p>Alat belum tersedia: {{ $toolsDown->pluck('label')->join(', ') }} (ERR-04).</p>@endif
            @if ($recurringAiFailures >= 3)<p>{{ $recurringAiFailures }} run gagal karena layanan AI atau alat dalam 24 jam terakhir.</p>@endif
        </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
        <x-stat-card label="Pengguna aktif" :value="$activeUsers" icon="users" :href="Route::has('admin.users.index') ? route('admin.users.index') : null" />
        <x-stat-card label="Dokumen KB aktif" :value="$activeKb" icon="book" :href="Route::has('admin.kb.index') ? route('admin.kb.index') : null" />
        <x-stat-card label="Run gagal (7 hari)" :value="$failedRuns" icon="exclamation" />
        <x-stat-card label="Total laporan" :value="array_sum($counts)" icon="document" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <h2 class="px-4 py-3 border-b border-slate-200 text-sm font-semibold">Aktivitas terbaru</h2>
            <ul class="divide-y divide-slate-100 text-sm">
                @forelse ($recentAudit as $log)
                    <li class="px-4 py-2 flex flex-wrap gap-x-3">
                        <span class="text-slate-600 tabular-nums">@dt($log->created_at)</span>
                        <span class="font-medium">{{ $log->actor?->name ?? 'Sistem' }}</span>
                        <span class="text-slate-700">{{ $log->action }}</span>
                        @if ($log->subject_type)<span class="text-slate-500">{{ $log->subject_type }}#{{ $log->subject_id }}</span>@endif
                    </li>
                @empty
                    <li><x-empty-state title="Belum ada aktivitas." icon="list" /></li>
                @endforelse
            </ul>
        </section>
        <div class="space-y-6">
            <section class="card">
                <h2 class="px-4 py-3 border-b border-slate-200 text-sm font-semibold">Laporan per status</h2>
                <ul class="p-4 space-y-2">
                    @foreach (\App\Enums\ReportStatus::cases() as $st)
                        <li class="flex items-center justify-between gap-2"><x-status-badge :status="$st" /><span class="tabular-nums font-medium">{{ $counts[$st->value] ?? 0 }}</span></li>
                    @endforeach
                </ul>
            </section>
            <section class="card">
                <h2 class="px-4 py-3 border-b border-slate-200 text-sm font-semibold">Alat dan AI</h2>
                <ul class="p-4 space-y-1 text-sm">
                    @foreach ($tools as $t)
                        @continue(str_starts_with($t['label'], 'Ekstensi'))
                        <li class="flex justify-between gap-2"><span>{{ $t['label'] }}</span>
                            <span class="{{ $t['ok'] ? 'text-emerald-700' : 'text-red-700' }}">{{ $t['ok'] ? 'Tersedia' : 'Tidak ada' }}</span></li>
                    @endforeach
                    <li class="flex justify-between gap-2 pt-2 border-t border-slate-100"><span>ai:probe terakhir</span>
                        <span>{{ $probe['finished_at'] ?? 'Belum dijalankan' }}</span></li>
                </ul>
            </section>
        </div>
    </div>
</x-app-layout>
