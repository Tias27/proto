<?php

namespace App\Services\Validation;

use App\Services\Kb\KbRetrieval;

/**
 * Menggabungkan pemeriksaan kode dan hasil AI (sudah lolos skema) untuk satu finding menjadi finding_checks,
 * sinyal untuk rule engine, dan alasan penanda review manusia.
 * - FR-VAL-04, PRD 12.4: hasil deterministik menang atas AI untuk item yang sama; penilaian AI tetap dicatat di details.
 * - BR-11: gambar tanpa penjelasan tidak membuat finding terbukti.
 * - PRD 12.3 (Q-04): tanpa vision, EV-SUPPORTS atas bukti gambar selalu ditandai review manusia.
 * - AIV-12, DESIGN 7.4: penanda review tidak dapat dihapus oleh AI.
 */
class FindingAssessor
{
    private const CATEGORY_LABELS = ['name' => 'nama', 'description' => 'deskripsi', 'severity_cvss' => 'severity dan CVSS', 'references' => 'standar dan referensi', 'evidence' => 'bukti'];

    /**
     * @param  array<string, mixed>  $san  data finding tersensor (yang dikirim ke AI)
     * @param  array{cvss: CheckResult, required: CheckResult, standards: CheckResult, evidence: ?CheckResult}  $det
     * @param  array<string, mixed>  $ai  hasil AiOutputValidator
     * @param  array<string, mixed>  $prompt  meta hasil PromptBuilder::build
     * @return array{checks: list<CheckResult>, signals: list<string>, needs_human_review: bool, review_reasons: list<string>,
     *     fix_notes: list<string>, ai_suggestions: list<string>, confidence: ?float, kb_context: list<array<string, mixed>>, warnings: list<string>}
     */
    public function assess(array $san, int $imageCount, array $det, KbRetrieval $retrieval, array $ai, array $prompt, bool $vision, array $templateConfig): array
    {
        $reasons = [];
        $warnings = $ai['warnings'];
        $haystack = self::normalize($prompt['quote_source']);
        $evidenceText = trim((string) ($san['evidence_text'] ?? ''));
        $refFound = $retrieval->found() && $prompt['sent_refs'] !== [];

        $checks = [];
        foreach (PromptBuilder::CATEGORIES as $category) {
            $c = $ai['checks'][$category];
            $label = self::CATEGORY_LABELS[$category];
            [$quotes, $dropped] = self::verifyQuotes($c['quotes'], $haystack);
            $details = [];
            $review = false;
            if ($dropped && $category === 'evidence' && $prompt['images_sent'] !== []) {
                // Jalur vision: kutipan dari gambar tidak ada di teks OCR, jadi disimpan terpisah sebagai kutipan gambar.
                $details['image_quotes'] = array_values(array_diff($c['quotes'], $quotes));
                $dropped = 0;
            }
            if ($dropped) {
                $warnings[] = "{$dropped} kutipan AI pada kategori {$label} tidak ditemukan di laporan dan dibuang.";
                $reasons[] = "Kutipan AI pada kategori {$label} tidak ditemukan di laporan.";
                $review = true;
            }
            if ($category !== 'evidence') {
                if ($c['status'] === 'tidak_sesuai' && $c['issues'] === []) {
                    $reasons[] = "Hasil AI tidak konsisten: kategori {$label} tidak sesuai tanpa kode temuan.";
                    $review = true;
                } elseif ($c['status'] === 'sesuai' && $c['issues'] !== []) {
                    $reasons[] = "Hasil AI tidak konsisten: kategori {$label} sesuai, tetapi memuat temuan.";
                    $review = true;
                } elseif ($c['status'] === 'tidak_dapat_ditentukan') {
                    $reasons[] = "AI tidak dapat menentukan kategori {$label}.";
                    $review = true;
                }
            }
            $checks[$category] = new CheckResult($category, 'ai', $c['status'], $c['reason'], $c['issues'], $quotes, $c['kb_refs'], $details, $review);
        }

        // Referensi KB (FR-VAL-02, ERR-08).
        $kbSignals = [];
        if (! $refFound) {
            $kbSignals[] = 'KB_REF_NOT_FOUND';
            $reasons[] = 'Referensi KB yang relevan tidak ditemukan.';
            $checks['references'] = self::with($checks['references'], needsHumanReview: true);
        }
        if ($ai['invalid_refs']) {
            $reasons[] = 'AI mengutip referensi yang tidak dikirim sebagai konteks: '.implode(', ', $ai['invalid_refs']).'.';
        }

        // Severity dan CVSS: bila kode menemukan masalah, hasil kode menang (FR-VAL-04). Sinyalnya sudah ada di
        // cvss_deterministic; penilaian AI hanya dicatat agar perbedaannya terlihat (PRD 12.4).
        $cvss = $det['cvss'];
        $aiSeverity = $checks['severity_cvss'];
        if ($cvss->signals !== []) {
            $checks['severity_cvss'] = new CheckResult('severity_cvss', 'deterministic', 'tidak_sesuai', $cvss->reason, [],
                $aiSeverity->quotes, $aiSeverity->kbRefs, ['ai' => self::summary($aiSeverity), 'overridden_by' => 'cvss_deterministic']);
        }

        // Bukti (PRD 12.3).
        $checks['evidence'] = $this->evidence($checks['evidence'], $det['evidence'], $imageCount, $evidenceText, $vision, $reasons);

        // Gambar yang tidak dapat diperiksa, keterkaitan rendah, dan pemotongan prompt (AIV-12, DESIGN 7.4, 7.5).
        if (($san['from_scan'] ?? false) && $imageCount === 0) {
            $reasons[] = 'Bukti berasal dari halaman hasil scan dan hanya dinilai dari teks OCR.';
        }
        if ((int) ($san['images_unverified'] ?? 0) > 0) {
            $reasons[] = $san['images_unverified'].' gambar bukti tidak dapat diperiksa sensor dan tidak dikirim ke AI.';
        }
        foreach ($san['images'] as $img) {
            if (($img['link_confidence'] ?? null) === 'low') {
                $reasons[] = "Keterkaitan gambar {$img['ref']} dengan finding rendah.";
            }
        }
        if ($vision && count($san['images']) > count($prompt['images_sent'])) {
            $reasons[] = (count($san['images']) - count($prompt['images_sent'])).' gambar tidak dikirim ke AI karena melebihi batas per finding.';
        }
        if ($prompt['truncated']) {
            $reasons[] = 'Teks finding terlalu panjang dan dipotong sebelum dikirim ke AI.';
        }
        if ($prompt['dropped_refs']) {
            $warnings[] = 'Referensi dipangkas karena batas konteks: '.implode(', ', $prompt['dropped_refs']).'.';
        }
        if ($ai['needs_human_review']) {
            $reasons[] = 'AI menandai finding perlu review manusia.';
        }

        $checks = array_merge(array_values($checks), array_values(array_filter([$cvss, $det['required'], $det['standards']])));
        $signals = array_values(array_unique(array_merge($kbSignals, ...array_map(fn (CheckResult $c) => $c->signals, $checks))));
        $reasons = array_values(array_unique($reasons));
        $sent = array_flip($prompt['sent_refs']);

        return [
            'checks' => $checks,
            'signals' => $signals,
            'needs_human_review' => $reasons !== [],
            'review_reasons' => $reasons,
            'fix_notes' => FixNotes::build($signals, $cvss->details, $templateConfig),
            'ai_suggestions' => $ai['fix_suggestions'],
            'confidence' => $ai['confidence'],
            'kb_context' => array_values(array_filter($retrieval->summary(), fn ($r) => isset($sent[$r['ref']]))),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /** @param list<string> $reasons */
    private function evidence(CheckResult $ai, ?CheckResult $presence, int $imageCount, string $evidenceText, bool $vision, array &$reasons): CheckResult
    {
        if ($presence) {
            // AC-10: bukti tidak ada (atau hanya dirujuk) ditentukan oleh kode.
            return new CheckResult('evidence', 'deterministic', $presence->status, $presence->reason, $presence->signals, $presence->quotes,
                $ai->kbRefs, ['ai' => self::summary($ai)], $ai->needsHumanReview);
        }

        $status = $ai->status;
        $reason = $ai->reason;
        $details = $ai->details;
        $review = $ai->needsHumanReview;
        if ($status === 'EV-SUPPORTS' && $imageCount > 0 && $evidenceText === '') {
            $status = 'EV-PARTIAL';
            $reason = 'Gambar tanpa penjelasan tidak membuat finding terbukti (BR-11). '.$reason;
            $details['ai_status'] = 'EV-SUPPORTS';
            $reasons[] = 'Bukti hanya berupa gambar tanpa penjelasan.';
            $review = true;
        } elseif ($status === 'EV-SUPPORTS' && $imageCount > 0 && ! $vision) {
            $reasons[] = 'Bukti gambar dinilai lewat teks OCR saja (vision tidak aktif).';
            $review = true;
        }
        $signal = match ($status) {
            'EV-MISSING' => 'EV_MISSING',
            'EV-UNRELATED' => 'EV_UNRELATED',
            'EV-UNREADABLE' => $evidenceText !== '' ? 'EV_UNREADABLE_WITH_OTHER' : 'EV_UNREADABLE_ONLY',
            'EV-PARTIAL' => 'EV_PARTIAL',
            'EV-UNCERTAIN' => 'EV_UNCERTAIN',
            default => null,
        };
        if ($status === 'EV-UNCERTAIN') {
            $reasons[] = 'Bukti belum dapat dinilai oleh AI.';
            $review = true;
        }

        return new CheckResult('evidence', 'ai', $status, $reason, array_values(array_filter(array_merge($signal ? [$signal] : [], $ai->signals))),
            $ai->quotes, $ai->kbRefs, $details, $review);
    }

    private static function with(CheckResult $c, bool $needsHumanReview): CheckResult
    {
        return new CheckResult($c->category, $c->source, $c->status, $c->reason, $c->signals, $c->quotes, $c->kbRefs, $c->details, $needsHumanReview);
    }

    private static function summary(CheckResult $c): array
    {
        return ['status' => $c->status, 'reason' => $c->reason, 'issues' => $c->signals];
    }

    /**
     * Kutipan harus ada di teks laporan (setelah normalisasi spasi, huruf, dan tanda kutip). Kutipan dengan elipsis
     * dicocokkan per potongan.
     *
     * @param  list<string>  $quotes
     * @return array{0: list<string>, 1: int}
     */
    public static function verifyQuotes(array $quotes, string $haystack): array
    {
        $kept = [];
        foreach ($quotes as $quote) {
            $pieces = array_filter(array_map([self::class, 'normalize'], preg_split('~\.\.\.|…~u', $quote)), fn ($p) => mb_strlen($p) >= 3);
            if ($pieces && ! array_filter($pieces, fn ($p) => ! str_contains($haystack, $p))) {
                $kept[] = $quote;
            }
        }

        return [$kept, count($quotes) - count($kept)];
    }

    public static function normalize(string $text): string
    {
        $text = str_replace(['“', '”', '„', '‘', '’', '`'], ['"', '"', '"', "'", "'", "'"], $text);

        return trim(preg_replace('~\s+~u', ' ', mb_strtolower($text)) ?? '', " \t\n\r\0\x0B\"'.,;:");
    }
}
