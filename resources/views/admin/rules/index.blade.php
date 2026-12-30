<x-app-layout title="Aturan Validasi">
    {{-- FR-CLS-03, PRD 15.1, DESIGN 19.11 --}}
    <x-page-header title="Aturan validasi" :subtitle="'Pemetaan temuan pemeriksaan ke klasifikasi finding. Versi himpunan aturan saat ini: '.$setVersion.'.'">
        <a href="{{ route('admin.rules.export') }}" class="btn-secondary"><x-icon name="download" class="h-4 w-4" />Unduh JSON</a>
    </x-page-header>

    <div class="space-y-4">
        <x-warning-banner title="Semua aturan berstatus USULAN">
            Aturan disusun dari tabel contoh PRD 15.1 sampai standar perusahaan diberikan. Perubahan berlaku untuk validasi berikutnya;
            hasil validasi yang sudah ada tetap memakai aturan saat validasinya berjalan. Penanda "perlu review manusia" tetap dipasang
            walau aturannya dinonaktifkan, dan finding bertanda itu minimal MINOR.
        </x-warning-banner>

        @if ($current->isEmpty())
            <section class="card"><x-empty-state title="Belum ada aturan." description="Jalankan php artisan db:seed --class=ValidationRuleSeeder." icon="adjustments" /></section>
        @endif

        @foreach ($categories as $cat => $catLabel)
            @continue(! isset($current[$cat]))
            <section class="card">
                <h2 class="px-5 pt-5 pb-3 text-base font-extrabold">{{ $catLabel }}</h2>
                <ul class="divide-y divide-ink-100">
                    @foreach ($current[$cat] as $rule)
                        <li class="px-4 py-3 text-sm">
                            <form method="POST" action="{{ route('admin.rules.update', $rule) }}" class="flex flex-col gap-3 md:flex-row md:items-center"
                                  data-confirm="Simpan perubahan aturan {{ $rule->code }} sebagai versi baru?">
                                @csrf @method('PATCH')
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium break-words">{{ $rule->description }}
                                        @if ($rule->is_proposal)<span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-900">USULAN</span>@endif
                                        @unless ($rule->is_enabled)<span class="ml-1 rounded bg-ink-200 px-1.5 py-0.5 text-xs font-semibold text-ink-700">NONAKTIF</span>@endunless
                                    </p>
                                    <p class="text-xs text-ink-500"><code>{{ $rule->code }}</code> · v{{ $rule->version }} · diubah @dt($rule->updated_at){{ $rule->changer ? ' oleh '.$rule->changer->name : '' }}</p>
                                </div>
                                <label class="inline-flex items-center gap-2"><input type="hidden" name="is_enabled" value="0">
                                    <input type="checkbox" name="is_enabled" value="1" class="rounded border-ink-300" @checked($rule->is_enabled)> Aktif</label>
                                <label class="sr-only" for="cls-{{ $rule->id }}">Klasifikasi default</label>
                                <select id="cls-{{ $rule->id }}" name="default_class" class="input md:w-40">
                                    @foreach ([\App\Enums\FindingClass::Minor, \App\Enums\FindingClass::Major] as $c)
                                        <option value="{{ $c->value }}" @selected($rule->default_class === $c)>{{ $c->label() }}</option>
                                    @endforeach
                                </select>
                                <button class="btn-secondary btn-sm">Simpan</button>
                            </form>
                            @if (isset($history[$rule->code]))
                                <details class="mt-2 text-xs text-ink-600">
                                    <summary class="cursor-pointer">Riwayat versi ({{ $history[$rule->code]->count() }})</summary>
                                    <ul class="mt-1 space-y-0.5">
                                        @foreach ($history[$rule->code]->sortByDesc('version') as $old)
                                            <li>v{{ $old->version }}: {{ $old->default_class->label() }}, {{ $old->is_enabled ? 'aktif' : 'nonaktif' }} · @dt($old->created_at){{ $old->changer ? ' · '.$old->changer->name : '' }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-app-layout>
