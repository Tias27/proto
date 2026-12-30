<?php

namespace App\Services\Validation;

use App\Enums\FindingClass;
use App\Enums\ReportStatus;
use App\Models\Finding;
use App\Models\FindingCheck;
use App\Models\FindingClassification;
use App\Models\Report;
use App\Models\ReportRevision;
use App\Models\ValidationRun;
use App\Services\Ai\AiCapabilities;
use App\Services\Ai\AiChatClient;
use App\Services\Ai\AiException;
use App\Services\Ai\AiResponse;
use App\Services\Extraction\TemplateConfig;
use App\Services\Kb\KbNotActive;
use App\Services\Kb\KbRetriever;
use App\Services\Sanitization\SanitizationService;
use App\Services\Workflow\ReportWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DESIGN 14 (langkah S8 sampai N1): validasi semua finding satu revisi setelah sensor berhasil.
 * - Versi KB, aturan, prompt, dan template dibekukan di validation_runs saat run dimulai (BR-15, FR-CLS-03, FR-VAL-08).
 * - Hasil per finding disimpan begitu selesai; bila satu finding gagal setelah retry, seluruh run FAILED (DESIGN 14.1)
 *   dan hasilnya tidak pernah ditampilkan (hanya run `completed` yang dipakai).
 * - Status laporan ditulis oleh rule engine (BR-01 s.d. BR-03, BR-06), satu transaksi dengan penyelesaian run dan audit.
 * Pengecualian: KbNotActive (ERR-07), ValidationFailed (ERR-06, RULES-EMPTY), AiException (ERR-05 dan lainnya).
 */
class ValidationPipeline
{
    public function __construct(
        private readonly AiChatClient $chat,
        private readonly AiCapabilities $capabilities,
        private readonly KbRetriever $retriever,
        private readonly RuleEngine $rules,
        private readonly PromptBuilder $prompts,
        private readonly AiOutputValidator $validator,
        private readonly FindingAssessor $assessor,
        private readonly ReportWorkflow $workflow,
    ) {}

    /** @param array{findings: array<int, array<string, mixed>>} $sanitized hasil SanitizationService::run */
    public function run(ReportRevision $revision, array $sanitized, ?int $triggeredBy = null): ValidationRun
    {
        $kbSet = $this->retriever->requireActiveVersionSet();
        $snapshot = $this->rules->snapshot();
        if ($snapshot === []) {
            throw new ValidationFailed('RULES-EMPTY', 'Tidak ada aturan validasi yang berlaku.');
        }
        $extraction = $revision->extraction()->with('templateProfile')->first();
        $templateConfig = $extraction?->templateProfile?->config ?: TemplateConfig::dummyDefault();
        $vision = $this->capabilities->vision();

        // Run yang terhenti (worker mati) tidak pernah dilanjutkan sebagai hasil.
        ValidationRun::where('revision_id', $revision->id)->where('status', 'running')
            ->update(['status' => 'failed', 'error_code' => 'ABORTED', 'error_message' => 'Run terhenti sebelum selesai.', 'finished_at' => now()]);

        $run = ValidationRun::create([
            'revision_id' => $revision->id,
            'model' => $this->chat->modelName(),
            'embedding_model' => $this->capabilities->embeddingModel(),
            'prompt_version' => PromptBuilder::version(),
            'kb_version_set' => $kbSet,
            'rule_version' => $this->rules->setVersion(),
            'rules_snapshot' => $snapshot,
            'template_profile_id' => $extraction?->template_profile_id,
            'retrieval_mode' => $this->capabilities->embeddingModel() ? 'hybrid' : 'fulltext',
            'vision_used' => $vision,
            'status' => 'running',
            'started_at' => now(),
            'triggered_by' => $triggeredBy,
        ]);

        $stats = ['prompt' => null, 'completion' => null, 'calls' => 0, 'retries' => 0];
        $warnings = [];
        $modes = [];
        $findings = Finding::where('revision_id', $revision->id)->orderBy('ordinal')->get();
        $versionIds = array_column($kbSet, 'version_id');
        $scanPages = $this->scanPages($extraction?->payload ?? []);

        try {
            foreach ($findings as $i => $finding) {
                $revision->forceFill(['processing_stage' => 'validation', 'progress_done' => $i, 'progress_total' => $findings->count()])->save();
                $san = $sanitized['findings'][$finding->id] ?? throw new ValidationFailed('ERR-06', "Data tersensor finding {$finding->ordinal} tidak tersedia.");
                $imageCount = count($san['images']) + (int) $san['images_unverified'];
                $san['from_scan'] = isset($scanPages[$this->findingPage($extraction?->payload ?? [], $finding->ref)]);

                // SEC-10: teks yang menyerupai instruksi dicatat sebagai peringatan; AI diperintahkan memperlakukannya sebagai data.
                if ($this->suspicious($san)) {
                    $warnings[] = "Finding {$finding->ordinal} memuat teks yang menyerupai instruksi untuk AI; teks diperlakukan sebagai data (SEC-10).";
                }

                $retrieval = $this->retriever->retrieve(KbRetriever::queryForFinding($san), $versionIds);
                $modes[] = $retrieval->mode;
                foreach ($retrieval->warnings as $w) {
                    $warnings[] = "Finding {$finding->ordinal}: {$w}";
                }

                $raw = $finding->only(['title', 'description', 'cvss_score_raw', 'cvss_score', 'cvss_vector', 'severity', 'asset_type', 'base_url',
                    'endpoint', 'affected_resources', 'standards', 'recommendation', 'evidence_text', 'risk']);
                $det = [
                    'cvss' => (new CvssChecker)->check($raw),
                    'required' => (new RequiredFieldsChecker)->check($raw, $imageCount, $templateConfig),
                    'standards' => (new StandardsFormatChecker)->check($finding->standards),
                    'evidence' => (new EvidencePresenceChecker)->check($finding->evidence_text, $imageCount, $san['from_scan']),
                ];
                $prompt = $this->prompts->build($san, $retrieval, [
                    'CVSS dan severity' => $det['cvss']->reason,
                    'Field wajib' => $det['required']->reason,
                    'Format standar' => $det['standards']->reason,
                    'Keberadaan bukti' => $det['evidence']?->reason ?? ($san['from_scan'] && $imageCount === 0
                        ? 'Finding berasal dari halaman hasil scan; gambar bukti menyatu dengan halaman dan isinya tersedia sebagai teks OCR pada Bukti Temuan.'
                        : 'Bukti tersedia; kesesuaiannya dinilai oleh Anda.'),
                ], $vision, $this->capabilities->maxContextTokens());

                $ai = $this->ask($prompt, $stats, $run, $finding);
                $result = $this->assessor->assess($san, $imageCount, $det, $retrieval, $ai, $prompt, $vision, $templateConfig);
                foreach ($result['warnings'] as $w) {
                    $warnings[] = "Finding {$finding->ordinal}: {$w}";
                }
                $classification = RuleEngine::classify($snapshot, $result['signals'], $result['needs_human_review']);

                DB::transaction(function () use ($run, $finding, $result, $classification) {
                    foreach ($result['checks'] as $check) {
                        FindingCheck::create($check->toRow($run->id, $finding->id));
                    }
                    FindingClassification::create([
                        'run_id' => $run->id, 'finding_id' => $finding->id, 'class' => $classification['class'],
                        'rule_codes' => $classification['rule_codes'], 'signals' => $result['signals'],
                        'needs_human_review' => $result['needs_human_review'], 'review_reasons' => $result['review_reasons'],
                        'fix_notes' => $result['fix_notes'], 'ai_suggestions' => $result['ai_suggestions'],
                        'kb_context' => $result['kb_context'], 'confidence' => $result['confidence'],
                    ]);
                });
            }
        } catch (Throwable $e) {
            $run->forceFill($this->totals($stats) + [
                'status' => 'failed', 'finished_at' => now(), 'warnings' => array_values(array_unique($warnings)) ?: null,
                'error_code' => $e instanceof ValidationFailed || $e instanceof AiException ? $e->errorCode : ($e instanceof KbNotActive ? 'ERR-07' : 'ERR-13'),
                'error_message' => mb_substr($e->getMessage(), 0, 250),
            ])->save();
            throw $e;
        }

        return $this->complete($revision, $run, $stats, $warnings, $modes, $findings->count());
    }

    /** FR-VAL-05: respons yang gagal skema diulang (AI_MAX_RETRIES), lalu ERR-06. */
    private function ask(array $prompt, array &$stats, ValidationRun $run, Finding $finding): array
    {
        $messages = $prompt['messages'];
        $max = (int) config('ai.max_schema_retries');
        for ($attempt = 0; ; $attempt++) {
            $response = $this->chat->complete($messages, [
                'json_mode' => $this->capabilities->jsonMode(), 'max_tokens' => (int) config('validation.ai_output_tokens'),
            ]);
            $this->tally($stats, $response);
            try {
                return $this->validator->validate($response->content, $prompt['finding_ref'], $prompt['sent_refs']);
            } catch (AiOutputInvalid $e) {
                // Hanya aturan yang dilanggar yang dicatat, tanpa isi respons (DESIGN 7.7).
                Log::warning('Respons AI gagal validasi skema.', ['run_id' => $run->id, 'finding' => $finding->ordinal, 'attempt' => $attempt + 1, 'rule' => $e->getMessage()]);
                if ($attempt >= $max) {
                    throw new ValidationFailed('ERR-06', "Respons AI finding {$finding->ordinal} tidak sesuai skema setelah ".($attempt + 1).' percobaan: '.$e->getMessage());
                }
                $stats['retries']++;
                $messages = [...$prompt['messages'], ['role' => 'assistant', 'content' => mb_substr($response->content, 0, 4000)], PromptBuilder::retryMessage($e->getMessage())];
            }
        }
    }

    private function complete(ReportRevision $revision, ValidationRun $run, array $stats, array $warnings, array $modes, int $total): ValidationRun
    {
        $classes = FindingClassification::where('run_id', $run->id)->get(['class', 'needs_human_review']);
        $summary = [
            'run_id' => $run->id, 'total' => $classes->count(),
            'pass' => $classes->where('class', FindingClass::Pass)->count(),
            'minor' => $classes->where('class', FindingClass::Minor)->count(),
            'major' => $classes->where('class', FindingClass::Major)->count(),
            'flagged' => $classes->where('needs_human_review', true)->count(),
        ];
        // BR-01: satu MAJOR -> RETURNED (sumber AI). BR-02, BR-03: selain itu PENDING_REVIEW, atau langsung APPROVED
        // (lolos pemeriksaan, sumber AI) bila tahap reviewer dimatikan.
        $to = match (true) {
            $summary['major'] > 0 => ReportStatus::Returned,
            ReportWorkflow::reviewEnabled() => ReportStatus::PendingReview,
            default => ReportStatus::Approved,
        };

        $this->workflow->transition($revision->report, $to,
            attributes: $to === ReportStatus::PendingReview ? [] : ['status_source' => 'ai'],
            action: 'validation.completed',
            within: function (Report $locked) use ($revision, $run, $stats, $warnings, $modes, $total) {
                $run->forceFill($this->totals($stats) + [
                    'status' => 'completed', 'finished_at' => now(),
                    'retrieval_mode' => in_array('hybrid', $modes, true) ? 'hybrid' : 'fulltext',
                    'warnings' => array_values(array_unique($warnings)) ?: null,
                ])->save();
                $revision->forceFill(['processing_status' => 'completed', 'processing_stage' => null, 'progress_done' => $total, 'progress_total' => $total,
                    'failure_code' => null, 'failure_message' => null, 'status_source' => $locked->status_source])->save();
            },
            auditExtra: $summary,
        );

        return $run->refresh();
    }

    /** Halaman yang dibaca dengan OCR (peringatan DOC-05 "halaman n"). @return array<int, true> */
    private function scanPages(array $payload): array
    {
        $pages = [];
        foreach ((array) ($payload['meta']['warnings'] ?? []) as $w) {
            if (($w['code'] ?? null) === 'DOC-05' && preg_match('~halaman (\d+)~', (string) ($w['location'] ?? ''), $m)) {
                $pages[(int) $m[1]] = true;
            }
        }

        return $pages;
    }

    private function findingPage(array $payload, ?string $ref): int
    {
        foreach ((array) ($payload['finding_candidates'] ?? []) as $c) {
            if (($c['id'] ?? null) === $ref) {
                return (int) ($c['page'] ?? 0);
            }
        }

        return 0;
    }

    private function tally(array &$stats, AiResponse $response): void
    {
        $stats['calls']++;
        $stats['retries'] += max(0, $response->attempts - 1);
        if ($response->promptTokens !== null) {
            $stats['prompt'] = (int) $stats['prompt'] + $response->promptTokens;
        }
        if ($response->completionTokens !== null) {
            $stats['completion'] = (int) $stats['completion'] + $response->completionTokens;
        }
    }

    private function totals(array $stats): array
    {
        return [
            'tokens_prompt' => $stats['prompt'], 'tokens_completion' => $stats['completion'],
            'tokens_total' => $stats['prompt'] === null && $stats['completion'] === null ? null : (int) $stats['prompt'] + (int) $stats['completion'],
            'ai_calls' => $stats['calls'], 'ai_retries' => $stats['retries'],
        ];
    }

    private function suspicious(array $san): bool
    {
        $text = implode("\n", array_map(fn ($f) => (string) ($san[$f] ?? ''), SanitizationService::FINDING_FIELDS))
            ."\n".implode("\n", array_map(fn ($i) => (string) ($i['ocr_text'] ?? ''), $san['images']));
        foreach ((array) config('validation.suspicious_patterns') as $pattern) {
            if (preg_match($pattern, $text)) {
                return true;
            }
        }

        return false;
    }
}
