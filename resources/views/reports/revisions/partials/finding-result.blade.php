{{-- Hasil validasi satu finding (DESIGN 19.4, FR-PTR-02, FR-PTR-03, FR-VAL-02, AIV-10, AIV-13) --}}
@php
    use App\Support\ValidationResultView as V;
    $cls = $result?->classifications[$f->id] ?? null;
    $checks = $result?->checks[$f->id] ?? collect();
    $chunks = $result?->chunks ?? collect();
    $kbRefs = collect((array) $cls?->kb_context)->keyBy('ref');
    $imgs = $revision->images->where('finding_id', $f->id);
@endphp
<details class="group" @if ($cls?->class?->value === 'MAJOR') open @endif>
    <summary class="px-4 py-3 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between cursor-pointer list-none hover:bg-slate-50">
        <div class="min-w-0">
            <p class="font-medium text-slate-900 break-words">{{ $f->ordinal }}. {{ $f->title ?: '(tanpa judul)' }}</p>
            <p class="text-xs text-slate-600">
                CVSS {{ $f->cvss_score ?? '-' }}@if ($f->severity) · {{ $f->severity }}@endif
                @unless ($f->template_match) · <span class="text-amber-800">tidak cocok dengan template</span>@endunless
                · {{ $imgs->count() }} gambar bukti
            </p>
            @foreach ((array) $f->warnings as $w)
                <p class="text-xs text-amber-800">{{ $w['message'] ?? $w }}</p>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if ($cls?->needs_human_review)<x-review-flag />@endif
            <x-class-badge :value="$cls?->class" />
            <x-icon name="list" class="h-4 w-4 text-slate-400 group-open:rotate-90 transition-transform" />
        </div>
    </summary>

    <div class="px-4 pb-4 space-y-4">
        @if (! $cls)
            <p class="text-sm text-slate-600">Hasil validasi untuk finding ini belum tersedia.</p>
        @else
            @if ($cls->needs_human_review)
                <div class="rounded-md bg-sky-50 ring-1 ring-sky-200 p-3 text-sm text-sky-900">
                    <p class="font-medium">Perlu review manusia</p>
                    <ul class="mt-1 list-disc pl-5 space-y-0.5">
                        @foreach ((array) $cls->review_reasons as $reason)<li>{{ $reason }}</li>@endforeach
                    </ul>
                </div>
            @endif

            @if ($cls->fix_notes)
                <div>
                    <h4 class="text-sm font-semibold text-slate-900">Catatan perbaikan</h4>
                    <ul class="mt-1 list-disc pl-5 text-sm text-slate-800 space-y-0.5">
                        @foreach ($cls->fix_notes as $note)<li>{{ $note }}</li>@endforeach
                    </ul>
                </div>
            @endif
            @if ($cls->rule_codes)
                <p class="text-xs text-slate-600">Aturan yang terpicu: @foreach ($cls->rule_codes as $code)<code class="mr-1">{{ $code }}</code>@endforeach</p>
            @endif

            <div class="grid gap-3 lg:grid-cols-2">
                @foreach (V::CATEGORY_LABELS as $category => $label)
                    @php $c = $checks[$category] ?? null; @endphp
                    @continue(! $c)
                    <section class="rounded-md ring-1 ring-slate-200 p-3 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h4 class="font-semibold text-slate-900">{{ $label }}</h4>
                            <span class="flex items-center gap-1.5">
                                <span class="text-xs text-slate-500">{{ $c->source === 'ai' ? 'AI' : 'Sistem' }}</span>
                                <span class="badge {{ V::statusClasses($c->status) }}">{{ V::statusLabel($c->status) }}</span>
                            </span>
                        </div>
                        <p class="mt-1.5 text-slate-800 whitespace-pre-line break-words">{{ $result->text($c->reason) }}</p>

                        @if ($category === 'cvss_deterministic' && ($c->details['vector_checked'] ?? false) && isset($c->details['computed_score']))
                            {{-- AIV-07: skor hitung ulang berdampingan dengan skor laporan; skor laporan tidak diubah (BR-06) --}}
                            <dl class="mt-2 grid grid-cols-2 gap-2 text-xs">
                                <div class="rounded bg-slate-50 p-2"><dt class="text-slate-600">Skor laporan</dt><dd class="text-base font-semibold">{{ $c->details['reported_score'] ?? '-' }}</dd></div>
                                <div class="rounded bg-slate-50 p-2"><dt class="text-slate-600">Hitung ulang vector (CVSS {{ $c->details['version'] ?? '' }})</dt><dd class="text-base font-semibold">{{ $c->details['computed_score'] }}</dd></div>
                            </dl>
                        @endif

                        @if (isset($c->details['ai']))
                            <p class="mt-2 text-xs text-slate-600">Penilaian AI untuk item ini: {{ V::statusLabel($c->details['ai']['status']) }}. Hasil pemeriksaan sistem yang dipakai (FR-VAL-04).</p>
                        @endif
                        @if (isset($c->details['ai_status']))
                            <p class="mt-2 text-xs text-slate-600">Penilaian AI semula: {{ V::statusLabel($c->details['ai_status']) }}.</p>
                        @endif

                        @foreach (array_merge((array) $c->quotes, (array) ($c->details['image_quotes'] ?? [])) as $q)
                            <blockquote class="mt-2 border-l-2 border-slate-300 pl-2 text-xs text-slate-700 italic break-words">{{ $result->text($q) }}</blockquote>
                        @endforeach

                        @if ($c->kb_refs)
                            <p class="mt-2 flex flex-wrap gap-1">
                                @foreach ($c->kb_refs as $ref)
                                    <a href="#kb-{{ $f->id }}-{{ $ref }}" class="badge text-indigo-800 bg-indigo-50 ring-indigo-200 hover:underline" data-open-details="kb-{{ $f->id }}-{{ $ref }}">{{ $ref }}</a>
                                @endforeach
                            </p>
                        @endif
                        @if ($c->needs_human_review)
                            <p class="mt-2 text-xs text-sky-800"><x-icon name="eye" class="inline h-3.5 w-3.5" /> Perlu review manusia</p>
                        @endif
                    </section>
                @endforeach
            </div>

            @if ($cls->ai_suggestions)
                <div>
                    <h4 class="text-sm font-semibold text-slate-900">Saran dari AI <span class="font-normal text-slate-600">(usulan, perlu dikonfirmasi)</span></h4>
                    <ul class="mt-1 list-disc pl-5 text-sm text-slate-800 space-y-0.5">
                        @foreach ($cls->ai_suggestions as $s)<li class="break-words">{{ $result->text($s) }}</li>@endforeach
                    </ul>
                </div>
            @endif
            @if ($cls->confidence !== null)
                <p class="text-xs text-slate-600">Indikator keyakinan AI: {{ round($cls->confidence * 100) }}%. Nilai ini hanya indikator tambahan dan tidak menentukan klasifikasi (AIV-13).</p>
            @endif

            <div>
                <h4 class="text-sm font-semibold text-slate-900">Referensi KB yang dikirim sebagai konteks</h4>
                @if ($kbRefs->isEmpty())
                    <p class="text-sm text-amber-800 mt-1">Referensi tidak ditemukan di knowledge base.</p>
                @else
                    <div class="mt-1 space-y-1">
                        @foreach ($kbRefs as $ref => $k)
                            <details id="kb-{{ $f->id }}-{{ $ref }}" class="rounded-md ring-1 ring-slate-200 text-sm">
                                <summary class="px-3 py-2 cursor-pointer">
                                    <span class="badge text-indigo-800 bg-indigo-50 ring-indigo-200">{{ $ref }}</span>
                                    {{ $k['document_title'] }} (versi {{ $k['version_no'] }})@if ($k['heading_path']) · {{ $k['heading_path'] }}@endif
                                    @if ($k['is_dummy'] ?? false)<span class="text-xs text-amber-800">· DUMMY</span>@endif
                                </summary>
                                <p class="px-3 pb-3 text-xs text-slate-700 whitespace-pre-line break-words">{{ $chunks[$k['chunk_id']]->body ?? 'Isi referensi tidak tersedia.' }}</p>
                            </details>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <details class="rounded-md ring-1 ring-slate-200 text-sm">
            <summary class="px-3 py-2 cursor-pointer font-medium">Teks finding dari laporan</summary>
            <dl class="px-3 pb-3 grid gap-2">
                @foreach (['description' => 'Deskripsi', 'cvss_score_raw' => 'CVSS Score', 'cvss_vector' => 'Vector CVSS', 'affected_resources' => 'Sumber Daya Terpengaruh', 'standards' => 'Standar', 'recommendation' => 'Rekomendasi', 'evidence_text' => 'Bukti Temuan', 'risk' => 'Risiko'] as $key => $label)
                    <div><dt class="text-xs text-slate-600">{{ $label }}</dt><dd class="whitespace-pre-line break-words">{{ $f->{$key} ?: '(kosong)' }}</dd></div>
                @endforeach
            </dl>
        </details>
    </div>
</details>
