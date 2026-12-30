{{-- Hasil validasi satu finding (DESIGN 19.4, FR-PTR-02, FR-PTR-03, FR-VAL-02, FR-VAL-06): masalah lebih dulu, yang sesuai dilipat. --}}
@php
    use App\Support\ValidationResultView as V;
    use App\Support\Ui;
    $simple = Ui::simple(); // bahasa awam untuk audiens non-teknis
    $cls = $result?->classifications[$f->id] ?? null;
    [$issues, $ok] = $result ? $result->split($f->id) : [[], []];
    $kbRefs = collect((array) $cls?->kb_context)->keyBy('ref');
    $imgs = $revision->images->where('finding_id', $f->id);
    $marks = ['major' => 'mark-major', 'minor' => 'mark-minor', 'review' => 'mark-review'];
    $dot = ['MAJOR' => 'bg-red-500 text-white', 'MINOR' => 'bg-amber-400 text-amber-950', 'PASS' => 'bg-emerald-500 text-white'][$cls?->class?->value ?? ''] ?? 'bg-ink-200 text-ink-700';
@endphp
<article id="finding-{{ $f->id }}" class="card p-5 sm:p-6 scroll-mt-20">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="flex min-w-0 gap-3.5">
            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-xs font-bold {{ $dot }}">{{ $f->ordinal }}</span>
            <div class="min-w-0">
                <h3 class="text-[17px] font-semibold leading-snug text-ink-950 break-words">{{ $f->title ?: '(tanpa judul)' }}</h3>
                <p class="mt-0.5 text-sm text-ink-500">
                    @if ($simple)
                        CVSS {{ $f->cvss_score ?? '-' }}@if ($f->severity), tingkat bahaya {{ mb_strtolower(Ui::severity($f->severity)) }}@endif.
                    @else
                        CVSS {{ $f->cvss_score ?? '-' }}@if ($f->severity), {{ $f->severity }}@endif.
                    @endif
                    {{ $imgs->count() ? $imgs->count().' gambar bukti.' : 'Tanpa gambar bukti.' }}
                    @unless ($f->template_match)<span class="text-amber-800">{{ $simple ? 'Format belum sesuai template.' : 'Tidak cocok dengan template.' }}</span>@endunless
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 sm:justify-end shrink-0 pl-12 sm:pl-0">
            @if ($cls?->needs_human_review)<x-review-flag />@endif
            <x-class-badge :value="$cls?->class" />
        </div>
    </header>

    @foreach ((array) $f->warnings as $w)
        <p class="mt-3 text-sm text-amber-800">{{ Ui::plain($w['message'] ?? $w) }}</p>
    @endforeach

    @if (! $cls)
        <p class="mt-4 text-sm text-ink-500">Hasil pemeriksaan untuk finding ini belum tersedia.</p>
    @else
        @if ($issues)
            <ul class="mt-5 space-y-4">
                @foreach ($issues as $c)
                    @php $level = $result->level($c); $reason = $result->reason($c->reason); @endphp
                    <li class="mark {{ $marks[$level] }}">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <h4 class="font-semibold text-ink-950">{{ V::categoryLabel($c->category) }}</h4>
                            <span class="badge {{ V::statusClasses($c->status) }}">{{ V::statusLabel($c->status) }}</span>
                            @if ($c->needs_human_review)<span class="badge bg-sky-50 text-sky-800"><x-icon name="eye" class="h-3.5 w-3.5" />{{ Ui::reviewLabel() }}</span>@endif
                        </div>
                        <p class="mt-1 text-[15px] leading-relaxed text-ink-800 break-words">{{ $reason }}</p>

                        @if ($c->category === 'cvss_deterministic')
                            @php
                                $cd = (array) $c->details;
                                $hasComputed = isset($cd['computed_score']);
                                $scoreOk = $hasComputed && (float) ($cd['reported_score'] ?? -1) === (float) $cd['computed_score'];
                                $sevWrong = in_array('SEVERITY_BAND_MISMATCH', (array) $c->issues, true) && ! empty($cd['band_severity']);
                            @endphp
                            <div class="mt-2 flex flex-wrap gap-2">
                                @if ($hasComputed)
                                    {{-- AIV-07: skor hitung ulang berdampingan dengan skor laporan; skor laporan tidak diubah (BR-06) --}}
                                    <p class="inline-flex items-center gap-3 rounded-2xl bg-ink-50 px-4 py-2 text-sm">
                                        <span>{{ $simple ? 'Skor di laporan' : 'Skor tertulis' }} <strong class="text-lg font-extrabold tabular-nums">{{ $cd['reported_score'] ?? '-' }}</strong></span>
                                        <x-icon name="compare" class="h-4 w-4 text-ink-400" />
                                        <span>{{ $simple ? 'Hitung ulang dari vector' : 'Dari vector' }} <strong class="text-lg font-extrabold tabular-nums">{{ $cd['computed_score'] }}</strong></span>
                                        @if ($scoreOk)
                                            <span class="inline-flex items-center gap-1 font-medium text-emerald-700"><x-icon name="check" class="h-4 w-4" />Skor sudah benar</span>
                                        @endif
                                    </p>
                                @endif
                                @if ($sevWrong)
                                    {{-- AIV-08: yang salah adalah label severity, bukan skornya --}}
                                    <p class="inline-flex items-center gap-3 rounded-2xl bg-red-50 px-4 py-2 text-sm text-red-900">
                                        <span>{{ $simple ? 'Tingkat di laporan' : 'Severity tertulis' }} <strong class="text-lg font-extrabold">{{ ($simple ? Ui::severity($cd['reported_severity'] ?? null) : ($cd['reported_severity'] ?? null)) ?? '-' }}</strong></span>
                                        <x-icon name="compare" class="h-4 w-4 text-red-400" />
                                        <span>{{ $simple ? 'Seharusnya' : 'Band skor' }} <strong class="text-lg font-extrabold">{{ $simple ? Ui::severity($cd['band_severity']) : $cd['band_severity'] }}</strong></span>
                                    </p>
                                @endif
                            </div>
                        @endif

                        @php $quotes = array_merge((array) $c->quotes, (array) ($c->details['image_quotes'] ?? [])); @endphp
                        @if ($quotes)
                            {{-- Kutipan bagian laporan (AIV-10); baris request/response HTTP memakai huruf mono --}}
                            <blockquote class="mt-2 space-y-1 rounded-xl bg-ink-50 px-3.5 py-2.5 text-sm text-ink-700">
                                @foreach ($quotes as $q)
                                    @php $code = (bool) preg_match('~^(GET|POST|PUT|PATCH|DELETE|HTTP/|Host:|\{|<)~', ltrim($q)); @endphp
                                    <p @class(['break-words', 'font-mono text-[13px]' => $code])>{{ $code ? $result->text($q) : '“'.$result->text($q).'”' }}</p>
                                @endforeach
                            </blockquote>
                        @endif

                        @if (! $simple || $c->kb_refs)
                        <p class="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs text-ink-500">
                            @if ($simple)<span>Rujukan:</span>@else
                            <span>{{ $c->source === 'ai' ? 'Dinilai AI' : 'Diperiksa sistem' }}</span>
                            @if (isset($c->details['ai']))<span class="rounded-full bg-ink-50 px-2 py-0.5">penilaian AI ({{ mb_strtolower(V::statusLabel($c->details['ai']['status'])) }}) tidak dipakai</span>@endif
                            @endif
                            @foreach ((array) $c->kb_refs as $ref)
                                <a href="#kb-{{ $f->id }}-{{ $ref }}" class="badge bg-brand-50 text-brand-800 hover:bg-brand-100" title="Rujukan dari pustaka standar" data-open-details="kb-{{ $f->id }}-{{ $ref }}">{{ $ref }}</a>
                            @endforeach
                            @if ($c->source === 'ai' && ! $c->kb_refs)<span class="rounded-full bg-ink-50 px-2 py-0.5 text-ink-400">tanpa referensi KB</span>@endif
                        </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mt-5 flex items-center gap-2 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">
                <x-icon name="check" class="h-5 w-5" />{{ $simple ? 'Semua bagian sudah sesuai.' : 'Semua pemeriksaan sesuai.' }}
            </p>
        @endif

        @if ($cls->needs_human_review && $cls->review_reasons && ! $simple)
            <div class="mt-5 rounded-2xl bg-sky-50 px-4 py-3 text-sm text-sky-950">
                <p class="font-bold">{{ Ui::reviewReasonTitle() }}</p>
                <ul class="mt-1 list-disc pl-5 space-y-0.5">
                    @foreach ($cls->review_reasons as $reason)<li>{{ Ui::plain($reason) }}</li>@endforeach
                </ul>
            </div>
        @endif

        @if ($cls->fix_notes)
            <div class="mt-5 rounded-xl bg-canvas px-4 py-3.5">
                <p class="font-semibold text-ink-950">Yang perlu diperbaiki</p>
                <ul class="mt-2 space-y-1.5 text-sm text-ink-800">
                    @foreach ($cls->fix_notes as $note)
                        <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-brand-600" /><span>{{ Ui::plain($note) }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif

    @if ($imgs->isNotEmpty() && ! ($simple && $cls?->class?->value === 'PASS'))
        <div class="mt-5 flex flex-wrap gap-2">
            @foreach ($imgs as $img)
                @if ($img->purged_at)
                    <span class="grid h-24 w-40 place-items-center rounded-xl bg-ink-50 px-2 text-center text-xs text-ink-500 ring-1 ring-ink-200">Gambar {{ $img->image_ref }} sudah dihapus sesuai masa simpan</span>
                    @continue
                @endif
                <button type="button" class="group relative h-24 w-40 overflow-hidden rounded-xl bg-white ring-1 ring-ink-200 hover:ring-brand-400"
                        data-zoom-src="{{ route('revisions.images.show', [$revision, $img, 'original']) }}" data-caption="Gambar {{ $img->image_ref }}, finding {{ $f->ordinal }}">
                    <img src="{{ route('revisions.images.show', [$revision, $img, 'original']) }}" alt="Gambar bukti {{ $img->image_ref }}" loading="lazy" class="h-full w-full object-contain">
                    @if ($img->sensor_status === 'skipped')<span class="absolute inset-x-0 bottom-0 bg-amber-100/95 px-1 text-[11px] font-bold text-amber-900">Tidak dikirim ke AI</span>@endif
                </button>
            @endforeach
        </div>
    @endif

    {{-- Rincian yang tidak mendesak: dilipat. Di v2 semuanya digabung di bawah satu "Detail lainnya". --}}
    @if ($simple)
    <details class="group/more mt-5 border-t border-ink-100 pt-4 text-sm">
        <summary class="flex cursor-pointer list-none items-center gap-1.5 font-semibold text-ink-600 hover:text-ink-900">Detail lainnya<x-icon name="chevron" class="h-4 w-4 text-ink-400 transition-transform group-open/more:rotate-90" /></summary>
    @endif
    <div @class(['flex flex-col gap-2 text-sm', 'mt-5 border-t border-ink-100 pt-4' => ! $simple, 'mt-3 rounded-2xl bg-canvas/60 p-4' => $simple])>
        @if ($ok)
            <details class="group/d">
                <summary class="cursor-pointer font-semibold text-emerald-800">{{ count($ok) }} {{ $simple ? 'bagian sudah sesuai' : 'pemeriksaan sesuai' }}</summary>
                <ul class="mt-2 space-y-2 pl-1">
                    @foreach ($ok as $c)
                        <li><span class="font-bold">{{ V::categoryLabel($c->category) }}.</span> <span class="text-ink-700">{{ $result->reason($c->reason) }}</span></li>
                    @endforeach
                </ul>
            </details>
        @endif
        @if ($cls && $simple && $cls->needs_human_review && $cls->review_reasons)
            <details>
                <summary class="cursor-pointer font-semibold text-sky-800">{{ Ui::reviewReasonTitle() }}?</summary>
                <ul class="mt-2 list-disc pl-5 space-y-0.5 text-ink-700">
                    @foreach ($cls->review_reasons as $reason)<li>{{ Ui::plain($reason) }}</li>@endforeach
                </ul>
            </details>
        @endif
        @if ($cls)
            <details>
                <summary class="cursor-pointer font-semibold text-ink-700">{{ $simple ? 'Rujukan standar yang dipakai' : 'Referensi KB yang dipakai' }} ({{ $kbRefs->count() }})</summary>
                @if ($kbRefs->isEmpty())
                    <p class="mt-2 text-amber-800">{{ $simple ? 'Tidak ada rujukan standar yang cocok.' : 'Tidak ada referensi relevan di knowledge base.' }}</p>
                @else
                    <div class="mt-2 space-y-1.5">
                        @foreach ($kbRefs as $ref => $k)
                            <details id="kb-{{ $f->id }}-{{ $ref }}" class="rounded-xl bg-ink-50">
                                <summary class="cursor-pointer px-3 py-2">
                                    <span class="badge bg-brand-50 text-brand-800">{{ $ref }}</span>
                                    <span class="font-semibold">{{ $k['heading_path'] ?: $k['document_title'] }}</span>
                                    <span class="text-ink-500">dari {{ $k['document_title'] }}, versi {{ $k['version_no'] }}@if ($k['is_dummy'] ?? false) (dummy)@endif</span>
                                </summary>
                                <p class="px-3 pb-3 text-ink-700 whitespace-pre-line break-words">{{ $result->chunks[$k['chunk_id']]->body ?? 'Isi referensi tidak tersedia.' }}</p>
                            </details>
                        @endforeach
                    </div>
                @endif
            </details>
            @if ($cls->ai_suggestions)
                <details>
                    <summary class="cursor-pointer font-semibold text-ink-700">Saran tambahan dari AI ({{ count($cls->ai_suggestions) }})</summary>
                    <ul class="mt-2 list-disc pl-5 space-y-1 text-ink-800">
                        @foreach ($cls->ai_suggestions as $s)<li class="break-words">{{ $result->text($s) }}</li>@endforeach
                    </ul>
                    <p class="mt-2 text-xs text-ink-500">Saran AI adalah usulan dan perlu dikonfirmasi.@if ($cls->confidence !== null) Keyakinan AI {{ round($cls->confidence * 100) }}%, hanya sebagai indikator dan tidak menentukan klasifikasi.@endif</p>
                </details>
            @endif
        @endif
        <details>
            <summary class="cursor-pointer font-semibold text-ink-700">{{ $simple ? 'Isi asli finding di laporan' : 'Teks finding dari laporan' }}</summary>
            <dl class="mt-2 grid gap-3 sm:grid-cols-2">
                @foreach (['description' => 'Deskripsi', 'cvss_score_raw' => 'CVSS Score', 'cvss_vector' => 'Vector CVSS', 'affected_resources' => 'Sumber Daya Terpengaruh', 'standards' => 'Standar', 'recommendation' => 'Rekomendasi', 'evidence_text' => 'Bukti Temuan', 'risk' => 'Risiko'] as $key => $label)
                    <div @class(['sm:col-span-2' => in_array($key, ['description', 'evidence_text'], true)])>
                        <dt>{{ $label }}</dt>
                        <dd @class(['whitespace-pre-line break-words', 'font-mono text-xs' => in_array($key, ['cvss_vector', 'evidence_text'], true), 'text-ink-400' => ! $f->{$key}])>{{ $f->{$key} ?: '(kosong)' }}</dd>
                    </div>
                @endforeach
            </dl>
        </details>
    </div>
    @if ($simple)
    </details>
    @endif
</article>
