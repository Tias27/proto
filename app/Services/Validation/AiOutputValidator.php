<?php

namespace App\Services\Validation;

/**
 * DESIGN 7.4, AIV-10, AIV-11, AIV-14: validasi respons AI sebelum dipakai.
 * - Pelanggaran struktur (bukan JSON, kategori hilang, status di luar daftar) melempar AiOutputInvalid (diulang, ERR-06).
 * - Field tidak dikenal dibuang dan dicatat sebagai peringatan.
 * - kb_refs di luar daftar yang dikirim dibuang dan finding ditandai perlu review (AIV-14, DESIGN 14 T7b).
 * - Kode issues di luar daftar kategori dibuang dengan peringatan.
 */
class AiOutputValidator
{
    private const TOP_KEYS = ['finding_ref', 'checks', 'fix_suggestions', 'needs_human_review', 'confidence'];

    private const CHECK_KEYS = ['status', 'reason', 'quotes', 'kb_refs', 'issues'];

    /**
     * @param  list<string>  $sentRefs
     * @return array{finding_ref: string, checks: array<string, array{status: string, reason: string, quotes: list<string>, kb_refs: list<string>, issues: list<string>}>,
     *     fix_suggestions: list<string>, needs_human_review: bool, confidence: ?float, warnings: list<string>, invalid_refs: list<string>}
     */
    public function validate(string $content, string $findingRef, array $sentRefs): array
    {
        $data = self::decode($content);
        $warnings = [];

        foreach (array_diff(array_keys($data), self::TOP_KEYS) as $key) {
            $warnings[] = 'Field tidak dikenal dibuang: '.self::label($key);
        }
        if (($data['finding_ref'] ?? null) !== $findingRef) {
            throw new AiOutputInvalid("finding_ref harus \"{$findingRef}\"");
        }
        if (! is_array($data['checks'] ?? null)) {
            throw new AiOutputInvalid('checks wajib berupa objek');
        }
        foreach (array_diff(array_keys($data['checks']), PromptBuilder::CATEGORIES) as $key) {
            $warnings[] = 'Kategori tidak dikenal dibuang: '.self::label($key);
        }

        $checks = [];
        $invalidRefs = [];
        foreach (PromptBuilder::CATEGORIES as $category) {
            $check = $data['checks'][$category] ?? null;
            if (! is_array($check)) {
                throw new AiOutputInvalid("checks.{$category} wajib ada");
            }
            foreach (array_diff(array_keys($check), self::CHECK_KEYS) as $key) {
                $warnings[] = "Field tidak dikenal dibuang: checks.{$category}.".self::label($key);
            }
            $allowed = $category === 'evidence' ? PromptBuilder::EVIDENCE_STATUSES : PromptBuilder::CHECK_STATUSES;
            if (! in_array($check['status'] ?? null, $allowed, true)) {
                throw new AiOutputInvalid("checks.{$category}.status harus salah satu dari: ".implode(', ', $allowed));
            }
            if (! is_string($check['reason'] ?? null) || trim($check['reason']) === '') {
                throw new AiOutputInvalid("checks.{$category}.reason wajib berupa teks");
            }
            foreach (['quotes', 'kb_refs', 'issues'] as $list) {
                if (isset($check[$list]) && (! is_array($check[$list]) || array_filter($check[$list], fn ($v) => ! is_string($v)))) {
                    throw new AiOutputInvalid("checks.{$category}.{$list} wajib berupa daftar teks");
                }
            }

            $refs = array_values(array_unique(array_map('trim', $check['kb_refs'] ?? [])));
            $bad = array_values(array_diff($refs, $sentRefs));
            if ($bad) {
                $invalidRefs = array_merge($invalidRefs, $bad);
                $warnings[] = "Kutipan referensi tidak valid dibuang pada {$category}: ".implode(', ', array_map([self::class, 'label'], $bad));
            }
            $issues = array_values(array_unique(array_map(fn ($c) => strtoupper(trim($c)), $check['issues'] ?? [])));
            $unknown = array_diff($issues, array_keys(PromptBuilder::ISSUE_CODES[$category]));
            if ($unknown) {
                $warnings[] = "Kode temuan tidak dikenal dibuang pada {$category}: ".implode(', ', array_map([self::class, 'label'], $unknown));
            }

            $checks[$category] = [
                'status' => $check['status'],
                'reason' => mb_substr(trim($check['reason']), 0, 2000),
                'quotes' => array_values(array_filter(array_map(fn ($q) => mb_substr(trim($q), 0, 500), $check['quotes'] ?? []), fn ($q) => $q !== '')),
                'kb_refs' => array_values(array_intersect($refs, $sentRefs)),
                'issues' => array_values(array_intersect($issues, array_keys(PromptBuilder::ISSUE_CODES[$category]))),
            ];
        }

        $suggestions = $data['fix_suggestions'] ?? [];
        if (! is_array($suggestions) || array_filter($suggestions, fn ($v) => ! is_string($v))) {
            throw new AiOutputInvalid('fix_suggestions wajib berupa daftar teks');
        }
        if (! is_bool($data['needs_human_review'] ?? null)) {
            throw new AiOutputInvalid('needs_human_review wajib boolean');
        }
        $confidence = $data['confidence'] ?? null;
        if ($confidence !== null && (! is_numeric($confidence) || $confidence < 0 || $confidence > 1)) {
            $warnings[] = 'confidence di luar rentang 0-1 dibuang';
            $confidence = null;
        }

        return [
            'finding_ref' => $findingRef,
            'checks' => $checks,
            'fix_suggestions' => array_values(array_filter(array_map(fn ($s) => mb_substr(trim($s), 0, 1000), $suggestions), fn ($s) => $s !== '')),
            'needs_human_review' => $data['needs_human_review'],
            'confidence' => $confidence === null ? null : round((float) $confidence, 3),
            'warnings' => $warnings,
            'invalid_refs' => array_values(array_unique($invalidRefs)),
        ];
    }

    /** JSON murni, dalam blok kode markdown, atau satu objek di tengah teks (hasil ai:probe: JSON lewat instruksi). */
    public static function decode(string $content): array
    {
        $text = trim($content);
        $candidates = [$text];
        if (preg_match('~```(?:json)?\s*(\{.*\})\s*```~s', $text, $m)) {
            $candidates[] = $m[1];
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start !== false && $end > $start) {
            $candidates[] = substr($text, $start, $end - $start + 1);
        }
        foreach ($candidates as $candidate) {
            $data = json_decode($candidate, true);
            if (is_array($data) && ! array_is_list($data)) {
                return $data;
            }
        }

        throw new AiOutputInvalid('respons bukan objek JSON');
    }

    /** Nama dari respons AI hanya dicatat sebagai label pendek yang aman. */
    private static function label(mixed $value): string
    {
        return mb_substr(preg_replace('~[^\w\-.:]~u', '', (string) $value), 0, 40);
    }
}
