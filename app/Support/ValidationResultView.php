<?php

namespace App\Support;

use App\Enums\CheckStatus;
use App\Enums\EvidenceStatus;
use App\Enums\FindingClass;
use App\Models\FindingCheck;
use App\Models\FindingClassification;
use App\Models\KbChunk;
use App\Models\ReportRevision;
use App\Models\ValidationRun;
use App\Services\Sanitization\TokenVault;
use App\Services\Validation\RuleEngine;
use Illuminate\Support\Collection;

/**
 * Data tampilan hasil validasi satu run (DESIGN 19.4, 19.7): klasifikasi, pemeriksaan per kategori, referensi KB.
 * Teks dari AI memuat token sensor; nilai asli dikembalikan hanya untuk ditampilkan di aplikasi (FR-SAN-01).
 */
class ValidationResultView
{
    /** Urutan tampil: lima kategori AIV-01 s.d. AIV-05, lalu pemeriksaan oleh kode. */
    public const CATEGORY_LABELS = [
        'name' => 'Nama finding',
        'description' => 'Deskripsi',
        'severity_cvss' => 'Severity dan CVSS',
        'references' => 'Standar dan referensi',
        'evidence' => 'Bukti',
        'cvss_deterministic' => 'Skor CVSS dihitung ulang',
        'required_fields' => 'Kelengkapan field',
        'standards_format' => 'Format standar',
    ];

    /** Padanan awam (UI v2). "Finding" dan "CVSS" tetap karena istilah standar. */
    public const PLAIN_CATEGORY_LABELS = [
        'severity_cvss' => 'Tingkat bahaya dan CVSS',
        'references' => 'Standar yang dirujuk',
        'cvss_deterministic' => 'Perhitungan ulang CVSS',
        'required_fields' => 'Kelengkapan isi',
        'standards_format' => 'Penulisan standar',
    ];

    public const AI_CATEGORIES = ['name', 'description', 'severity_cvss', 'references', 'evidence'];

    /** @var Collection<int, FindingClassification> */
    public Collection $classifications;

    /** @var Collection<int, Collection<string, FindingCheck>> */
    public Collection $checks;

    /** @var Collection<int, KbChunk> */
    public Collection $chunks;

    private ?TokenVault $vault = null;

    public function __construct(public readonly ValidationRun $run, private readonly ReportRevision $revision)
    {
        $this->classifications = $run->classifications()->get()->keyBy('finding_id');
        $this->checks = $run->checks()->orderBy('id')->get()->groupBy('finding_id')->map(fn ($c) => $c->keyBy('category'));
        $chunkIds = $this->classifications->flatMap(fn ($c) => array_column((array) $c->kb_context, 'chunk_id'))->unique()->values();
        $this->chunks = KbChunk::whereIn('id', $chunkIds)->get(['id', 'heading_path', 'body'])->keyBy('id');
    }

    /** Kembalikan token sensor ke nilai asli untuk tampilan. */
    public function text(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $this->vault ??= new TokenVault($this->revision);

        return $this->vault->restore($value);
    }

    /**
     * Alasan untuk dibaca pengguna: token dikembalikan, awalan baku "referensi tidak ditemukan" dari AI dibuang
     * (ditampilkan sebagai penanda terpisah), dan kode requirement tidak ditampilkan.
     */
    public function reason(?string $value): string
    {
        $text = $this->text($value);
        $text = preg_replace('~^\s*(berdasarkan isi finding,?\s*)?referensi( kb)? tidak ditemukan[^.]*\.\s*~iu', '', $text) ?? $text;
        $text = preg_replace('~\s*\((?:FR|AIV|BR|SEC|DOC|ERR|NFR|RAG)-[A-Z0-9-]+(?:[,;] ?(?:FR|AIV|BR|SEC|DOC|ERR|NFR|RAG)-[A-Z0-9-]+)*\)~u', '', $text) ?? $text;

        $text = Ui::plain($text);

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    public static function categoryLabel(string $category): string
    {
        return (Ui::simple() ? (self::PLAIN_CATEGORY_LABELS[$category] ?? null) : null) ?? self::CATEGORY_LABELS[$category] ?? $category;
    }

    /** Pemeriksaan yang dianggap bermasalah (tidak sesuai, belum dapat dinilai, atau perlu review). */
    public static function isIssue(FindingCheck $c): bool
    {
        return ! in_array($c->status, ['sesuai', 'EV-SUPPORTS'], true) || $c->needs_human_review || $c->issues;
    }

    /** Tingkat penanda: major, minor, atau review, dihitung dari snapshot aturan run ini. */
    public function level(FindingCheck $c): string
    {
        $class = RuleEngine::classify((array) $this->run->rules_snapshot, (array) $c->issues, false)['class'];

        return match ($class) {
            FindingClass::Major => 'major',
            FindingClass::Minor => 'minor',
            default => 'review',
        };
    }

    /**
     * Pemeriksaan satu finding dibagi menjadi masalah (urut major, minor, review) dan yang sesuai.
     * Untuk severity/CVSS yang hasilnya diambil dari sistem, baris hitung ulang tidak diulang sebagai masalah kedua.
     *
     * @return array{0: list<FindingCheck>, 1: list<FindingCheck>}
     */
    public function split(int $findingId): array
    {
        $checks = collect(self::CATEGORY_LABELS)->keys()->map(fn ($k) => $this->checks[$findingId][$k] ?? null)->filter();
        $overridden = ($checks->firstWhere('category', 'severity_cvss')?->details['overridden_by'] ?? null) === 'cvss_deterministic';
        $issues = $checks->filter(fn ($c) => self::isIssue($c) && ! ($overridden && $c->category === 'severity_cvss'));
        $order = ['major' => 0, 'minor' => 1, 'review' => 2];

        return [
            $issues->sortBy(fn ($c) => $order[$this->level($c)])->values()->all(),
            $checks->reject(fn ($c) => self::isIssue($c))->values()->all(),
        ];
    }

    public static function statusLabel(string $status): string
    {
        if ($status === 'tidak_dapat_ditentukan' && Ui::simple()) {
            return 'Belum bisa dinilai';
        }

        return CheckStatus::tryFrom($status)?->label() ?? EvidenceStatus::tryFrom($status)?->label() ?? $status;
    }

    public static function statusClasses(string $status): string
    {
        return match ($status) {
            'sesuai', 'EV-SUPPORTS' => 'text-emerald-700 bg-emerald-50 ring-emerald-200',
            'tidak_sesuai', 'EV-MISSING', 'EV-UNRELATED', 'EV-UNREADABLE' => 'text-red-700 bg-red-50 ring-red-200',
            'EV-PARTIAL', 'EV-UNCERTAIN' => 'text-amber-800 bg-amber-50 ring-amber-200',
            default => 'text-ink-700 bg-ink-50 ring-ink-200',
        };
    }

    public function retrievalLabel(): string
    {
        return $this->run->retrieval_mode === 'hybrid' ? 'Kata kunci dan kemiripan makna' : 'Kata kunci saja';
    }
}
