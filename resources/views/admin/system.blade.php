<x-app-layout title="Status Sistem">
    {{-- DESIGN 19.14: kesiapan alat CLI, kemampuan AI, dan antrean (ERR-04, FR-VAL-08) --}}
    <x-page-header title="Status sistem" subtitle="Kesiapan alat pemrosesan dokumen, kemampuan AI yang terverifikasi, dan antrean job." />

    <div class="space-y-4">
        {{-- PRD 21.3: syarat sebelum laporan asli boleh diproses (informasi, tidak memblokir proses) --}}
        @php $gateReady = collect($gate)->every(fn ($c) => $c['status'] === 'ok'); @endphp
        <section class="card" aria-labelledby="h-gate">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-200 px-4 py-3">
                <h2 id="h-gate" class="text-base font-extrabold">Syarat sebelum laporan asli diproses (PRD 21.3)</h2>
                <span @class(['badge', 'text-emerald-800 bg-emerald-50 ring-emerald-200' => $gateReady, 'text-red-700 bg-red-50 ring-red-200' => ! $gateReady])>
                    <x-icon :name="$gateReady ? 'check' : 'x-mark'" class="h-3.5 w-3.5" />{{ $gateReady ? 'Semua syarat terpenuhi' : 'Belum siap: pakai laporan dummy saja' }}
                </span>
            </div>
            <ul class="divide-y divide-ink-100">
                @foreach ($gate as $c)
                    <li class="flex gap-3 px-4 py-3 text-sm">
                        <span @class(['mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full',
                            'bg-emerald-100 text-emerald-700' => $c['status'] === 'ok', 'bg-red-100 text-red-700' => $c['status'] === 'fail', 'bg-ink-100 text-ink-600' => $c['status'] === 'manual'])>
                            <x-icon :name="['ok' => 'check', 'fail' => 'x-mark', 'manual' => 'eye'][$c['status']]" class="h-3 w-3" />
                        </span>
                        <div class="min-w-0">
                            <p class="font-semibold text-ink-900">{{ $c['label'] }} <span class="sr-only">({{ ['ok' => 'terpenuhi', 'fail' => 'belum terpenuhi', 'manual' => 'periksa manual'][$c['status']] }})</span></p>
                            <p class="mt-0.5 text-ink-600">{{ $c['detail'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        @if (! collect($ai)->firstWhere('label', 'Transport')['ok'])
            <x-warning-banner title="Endpoint AI memakai HTTP">
                Hanya boleh dipakai untuk uji dengan laporan dummy. Laporan asli baru boleh diproses setelah gerbang PRD 21.3 terpenuhi, termasuk endpoint HTTPS atau VPN.
            </x-warning-banner>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card">
                <div class="flex items-center justify-between gap-2 px-4 py-3 border-b border-ink-200">
                    <div>
                        <h2 class="text-base font-extrabold">Alat pemrosesan dokumen</h2>
                        <p class="text-xs text-ink-600">Diperiksa @if ($toolsCheckedAt) @dt(\Illuminate\Support\Carbon::parse($toolsCheckedAt)) @else - @endif</p>
                    </div>
                    <form method="POST" action="{{ route('admin.system.tools') }}">
                        @csrf
                        <button class="btn-secondary btn-sm"><x-icon name="spinner" class="h-4 w-4" />Periksa ulang</button>
                    </form>
                </div>
                <table class="table">
                    <thead><tr><th scope="col">Alat</th><th scope="col">Status</th><th scope="col">Versi</th></tr></thead>
                    <tbody class="divide-y divide-ink-100 bg-white">
                    @foreach ($tools as $t)
                        <tr>
                            <td>{{ $t['label'] }}</td>
                            <td class="{{ $t['ok'] ? 'text-emerald-700' : 'text-red-700' }}">{{ $t['ok'] ? 'Tersedia' : 'Tidak ada' }}</td>
                            <td class="font-mono text-xs">{{ $t['version'] ?? '-' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </section>

            <div class="space-y-4">
                <section class="card">
                    <div class="px-4 py-3 border-b border-ink-200">
                        <h2 class="text-base font-extrabold">Kemampuan AI yang berlaku</h2>
                        <p class="text-xs text-ink-600">Gabungan konfigurasi .env dan hasil ai:probe terakhir
                            @if ($probe) (@dt(\Illuminate\Support\Carbon::parse($probe['finished_at']))) @else (belum dijalankan) @endif.</p>
                    </div>
                    <dl class="divide-y divide-ink-100 text-sm">
                        @foreach ($ai as $row)
                            <div class="px-4 py-2 grid grid-cols-3 gap-2">
                                <dt class="text-ink-600">{{ $row['label'] }}</dt>
                                <dd class="col-span-2">
                                    <span @class(['font-medium', 'text-amber-800' => ! $row['ok']])>{{ $row['value'] }}</span>
                                    @if ($row['note'])<p class="text-xs text-ink-600">{{ $row['note'] }}</p>@endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                <section class="card p-5 text-sm">
                    <h2 class="text-base font-extrabold mb-2">Antrean job</h2>
                    <dl class="grid grid-cols-3 gap-2">
                        <div><dt class="text-ink-600">Menunggu</dt><dd class="text-lg font-semibold tabular-nums">{{ $queue['pending'] }}</dd></div>
                        <div><dt class="text-ink-600">Gagal</dt><dd @class(['text-lg font-semibold tabular-nums', 'text-red-700' => $queue['failed'] > 0])>{{ $queue['failed'] }}</dd></div>
                        <div><dt class="text-ink-600">Run AI gagal (24 jam)</dt><dd class="text-lg font-semibold tabular-nums">{{ $failedRuns->sum() }}</dd></div>
                    </dl>
                    @if ($queue['pending'] > 0 && $queue['oldest'] && $queue['oldest'] < now()->subMinutes(5)->timestamp)
                        <p class="mt-2 text-amber-800">Ada job yang menunggu lebih dari 5 menit. Pastikan worker berjalan: <code class="font-mono">php artisan queue:work</code></p>
                    @endif
                    @foreach ($failedRuns as $code => $total)
                        <p class="text-xs text-ink-600">{{ $code ?: 'tanpa kode' }}: {{ $total }}</p>
                    @endforeach
                </section>
            </div>
        </div>

        <section class="card">
            <div class="px-4 py-3 border-b border-ink-200">
                <h2 class="text-base font-extrabold">Hasil ai:probe terakhir</h2>
                <p class="text-xs text-ink-600">Jalankan dari server: <code class="font-mono">php artisan ai:probe</code> (opsi <code class="font-mono">--skip-context</code>, <code class="font-mono">--skip-rate</code>). Uji tidak mengirim data laporan.</p>
            </div>
            @if (! $probe)
                <x-empty-state title="ai:probe belum pernah dijalankan." description="Kemampuan vision, embedding, dan batas konteks belum terverifikasi (T-07)." icon="server" />
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th scope="col">Uji</th><th scope="col">Hasil</th><th scope="col">Keterangan</th></tr></thead>
                        <tbody class="divide-y divide-ink-100 bg-white">
                        @foreach ($probe['results'] as $r)
                            <tr>
                                <td class="whitespace-nowrap">{{ $r['label'] ?? '-' }}</td>
                                <td class="{{ ($r['ok'] ?? false) ? 'text-emerald-700' : 'text-amber-800' }}">{{ ($r['ok'] ?? false) ? 'OK' : 'Gagal' }}</td>
                                <td class="text-xs break-words max-w-xl">{{ $r['detail'] ?? '' }}@if (! empty($r['from_previous'])) <span class="text-ink-500">(hasil sebelumnya)</span>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
