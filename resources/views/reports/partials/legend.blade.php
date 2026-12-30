{{-- Cara membaca hasil (UI v2): arti tiap hasil dalam bahasa awam, dengan istilah resmi PRD 15 dalam kurung. --}}
<details class="group mt-5 text-sm">
    <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 font-medium text-brand-700 hover:text-brand-900">
        <x-icon name="info" class="h-4 w-4" />Cara membaca hasil
        <x-icon name="chevron" class="h-3.5 w-3.5 transition-transform group-open:rotate-90" />
    </summary>
    <dl class="mt-3 grid gap-3 rounded-xl bg-canvas/70 p-4 sm:grid-cols-2">
        @foreach ([[\App\Enums\FindingClass::Pass, 'bg-emerald-500'], [\App\Enums\FindingClass::Minor, 'bg-amber-400'], [\App\Enums\FindingClass::Major, 'bg-red-500']] as [$c, $dot])
            <div class="flex gap-2.5">
                <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
                <div><dt class="!text-sm !font-bold !text-ink-900">{{ $c->plainLabel() }} <span class="font-medium text-ink-400">({{ $c->label() }})</span></dt><dd class="text-ink-600">{{ $c->meaning() }}</dd></div>
            </div>
        @endforeach
        <div class="flex gap-2.5">
            <x-icon name="eye" class="mt-0.5 h-4 w-4 shrink-0 text-sky-700" />
            @if (\App\Support\Ui::review())
                <div><dt class="!text-sm !font-bold !text-ink-900">Perlu dicek reviewer</dt><dd class="text-ink-600">Sistem belum yakin, jadi keputusan akhirnya diserahkan ke reviewer.</dd></div>
            @else
                <div><dt class="!text-sm !font-bold !text-ink-900">Perlu dicek ulang</dt><dd class="text-ink-600">Sistem belum yakin dengan hasilnya. Baca alasannya dan pastikan sendiri isi finding tersebut.</dd></div>
            @endif
        </div>
        <div class="flex gap-2.5 sm:col-span-2">
            <x-icon name="book" class="mt-0.5 h-4 w-4 shrink-0 text-brand-700" />
            <div><dt class="!text-sm !font-bold !text-ink-900">Finding dan CVSS</dt><dd class="text-ink-600">Finding adalah satu temuan celah keamanan di laporan. CVSS adalah skor standar tingkat bahaya, dari 0 sampai 10.</dd></div>
        </div>
    </dl>
</details>
