<?php

namespace App\Support;

use App\Enums\CheckStatus;
use App\Enums\EvidenceStatus;
use App\Models\FindingCheck;
use App\Models\FindingClassification;
use App\Models\KbChunk;
use App\Models\ReportRevision;
use App\Models\ValidationRun;
use App\Services\Sanitization\TokenVault;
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
        'cvss_deterministic' => 'Hitung ulang CVSS (sistem)',
        'required_fields' => 'Field wajib (sistem)',
        'standards_format' => 'Format standar (sistem)',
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

    public static function statusLabel(string $status): string
    {
        return CheckStatus::tryFrom($status)?->label() ?? EvidenceStatus::tryFrom($status)?->label() ?? $status;
    }

    public static function statusClasses(string $status): string
    {
        return match ($status) {
            'sesuai', 'EV-SUPPORTS' => 'text-emerald-700 bg-emerald-50 ring-emerald-200',
            'tidak_sesuai', 'EV-MISSING', 'EV-UNRELATED', 'EV-UNREADABLE' => 'text-red-700 bg-red-50 ring-red-200',
            'EV-PARTIAL', 'EV-UNCERTAIN' => 'text-amber-800 bg-amber-50 ring-amber-200',
            default => 'text-slate-700 bg-slate-50 ring-slate-200',
        };
    }

    public function retrievalLabel(): string
    {
        return $this->run->retrieval_mode === 'hybrid' ? 'Kata kunci dan kemiripan makna' : 'Kata kunci saja';
    }
}
