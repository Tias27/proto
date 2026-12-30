<?php

namespace App\Services\Validation;

/**
 * Hasil satu pemeriksaan untuk satu finding (deterministik atau AI), siap disimpan sebagai finding_checks.
 * `signals` adalah kode temuan yang dipetakan ke aturan klasifikasi (PRD 15.1) oleh RuleEngine.
 */
final class CheckResult
{
    /**
     * @param  string  $status  sesuai | tidak_sesuai | tidak_dapat_ditentukan | EV-* (bukti)
     * @param  list<string>  $signals
     * @param  list<string>  $quotes
     * @param  list<string>  $kbRefs
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly string $category,
        public readonly string $source,
        public readonly string $status,
        public readonly string $reason,
        public readonly array $signals = [],
        public readonly array $quotes = [],
        public readonly array $kbRefs = [],
        public readonly array $details = [],
        public readonly bool $needsHumanReview = false,
    ) {}

    /** @return array<string, mixed> */
    public function toRow(int $runId, int $findingId): array
    {
        return [
            'run_id' => $runId, 'finding_id' => $findingId, 'category' => $this->category, 'source' => $this->source,
            'status' => $this->status, 'reason' => $this->reason, 'quotes' => $this->quotes, 'kb_refs' => $this->kbRefs,
            'issues' => $this->signals, 'details' => $this->details, 'needs_human_review' => $this->needsHumanReview,
        ];
    }
}
