<?php

namespace App\Services\Reports;

use App\Enums\ReportStatus;
use App\Events\RevisionQueued;
use App\Models\Report;
use App\Models\ReportFile;
use App\Models\ReportRevision;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\FileInspector;
use App\Services\Documents\InvalidDocument;
use App\Services\Workflow\InvalidTransition;
use App\Services\Workflow\ReportWorkflow;
use App\Support\Display;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * FR-UPL-01 s.d. FR-UPL-06: validasi isi file, penyimpanan privat dengan nama UUID, hash SHA-256,
 * deteksi duplikat, pembentukan laporan dan revisi. Tidak ada entri parsial bila gagal (ERR-01).
 */
class ReportUploadService
{
    public function __construct(
        private readonly FileInspector $inspector,
        private readonly ReportWorkflow $workflow,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * FR-UPL-04: cari revisi lain dengan hash yang sama.
     * Hanya laporan milik pengunggah yang ditampilkan detailnya; laporan pengguna lain hanya dihitung (SEC-13).
     *
     * @return array{own: list<array<string, mixed>>, others: int}
     */
    public function findDuplicates(string $sha256, User $user, ?int $exceptReportId = null): array
    {
        $revisions = ReportRevision::query()
            ->where('sha256', $sha256)
            ->when($exceptReportId, fn ($q) => $q->where('report_id', '!=', $exceptReportId))
            ->with('report:id,owner_id,project_name,project_code')
            ->orderBy('id')->get();

        $own = $revisions->filter(fn ($r) => $r->report->owner_id === $user->id)->map(fn ($r) => [
            'project' => $r->report->project_name,
            'project_code' => $r->report->project_code,
            'revision_no' => $r->revision_no,
            'uploaded_at' => Display::datetime($r->created_at),
            'url' => route('reports.show', $r->report_id),
        ])->values()->all();

        return ['own' => $own, 'others' => $revisions->filter(fn ($r) => $r->report->owner_id !== $user->id)->pluck('report_id')->unique()->count()];
    }

    /**
     * Periksa file dan hitung hash. Dipanggil sebelum apa pun disimpan.
     *
     * @return array{kind: string, mime: string, sha256: string}
     *
     * @throws InvalidDocument
     */
    public function inspect(UploadedFile $file): array
    {
        $info = $this->inspector->inspect($file->getRealPath(), $file->getClientOriginalName(), config('documents.report_extensions'));

        return $info + ['sha256' => hash_file('sha256', $file->getRealPath())];
    }

    /** @param array{project_name: string, project_code: string, notes?: ?string} $meta */
    public function createReport(User $owner, array $meta, UploadedFile $file, array $info): Report
    {
        $key = $this->store($file, $info['kind']);

        try {
            $report = DB::transaction(function () use ($owner, $meta, $file, $info, $key) {
                $report = Report::create([
                    'owner_id' => $owner->id,
                    'project_name' => $meta['project_name'],
                    'project_code' => $meta['project_code'],
                    'notes' => $meta['notes'] ?? null,
                    'status' => ReportStatus::Queued,
                    'status_changed_at' => now(),
                ]);
                $revision = $this->insertRevision($report, $owner, null, $file, $info, $key);

                $this->audit->log('report.uploaded', $report, after: [
                    'status' => ReportStatus::Queued->value,
                    'revision_no' => $revision->revision_no,
                    'sha256' => $info['sha256'],
                    'size' => $file->getSize(),
                    'kind' => $info['kind'],
                ], reportId: $report->id, actorId: $owner->id);

                return $report;
            });
        } catch (Throwable $e) {
            Storage::disk(config('documents.disk'))->delete($key);
            throw $e;
        }

        return $report;
    }

    /**
     * FR-UPL-05, BR-09: revisi hanya saat RETURNED dan tidak diklaim. Transisi RETURNED -> QUEUED.
     *
     * @throws InvalidTransition
     */
    public function createRevision(Report $report, User $uploader, ?string $notes, UploadedFile $file, array $info): ReportRevision
    {
        $key = $this->store($file, $info['kind']);
        $revision = null;

        try {
            $this->workflow->transition($report, ReportStatus::Queued,
                action: 'revision.uploaded',
                actorId: $uploader->id,
                guard: function (Report $locked) use ($uploader) {
                    if ($locked->owner_id !== $uploader->id || $locked->claimed_by !== null) {
                        throw new InvalidTransition($locked->status, ReportStatus::Queued,
                            'Revisi tidak dapat diunggah karena laporan sedang ditinjau.');
                    }
                },
                within: function (Report $locked) use (&$revision, $uploader, $notes, $file, $info, $key) {
                    $revision = $this->insertRevision($locked, $uploader, $notes, $file, $info, $key);
                },
                auditExtra: ['sha256' => $info['sha256'], 'size' => $file->getSize(), 'kind' => $info['kind']],
            );
        } catch (Throwable $e) {
            Storage::disk(config('documents.disk'))->delete($key);
            throw $e;
        }

        $report->refresh();

        return $revision;
    }

    private function insertRevision(Report $report, User $uploader, ?string $notes, UploadedFile $file, array $info, string $key): ReportRevision
    {
        $previous = $report->current_revision_id;
        $number = $report->latest_revision_no + 1;

        $revision = ReportRevision::create([
            'report_id' => $report->id,
            'revision_no' => $number,
            'previous_revision_id' => $previous,
            'uploaded_by' => $uploader->id,
            'sha256' => $info['sha256'],
            'notes' => $notes,
            'processing_status' => 'queued',
        ]);

        ReportFile::create([
            'revision_id' => $revision->id,
            'storage_key' => $key,
            'original_name' => $this->safeName($file->getClientOriginalName(), $info['kind']),
            'size' => $file->getSize(),
            'mime' => $info['mime'],
            'sha256' => $info['sha256'],
            'kind' => $info['kind'],
        ]);

        $report->forceFill(['current_revision_id' => $revision->id, 'latest_revision_no' => $number])->save();

        // Dikirim setelah commit agar worker tidak membaca data yang belum tersimpan.
        RevisionQueued::dispatch($revision->id);

        return $revision;
    }

    /** SEC-05: nama di disk memakai UUID. Nama asli tidak dipakai sebagai path. */
    private function store(UploadedFile $file, string $kind): string
    {
        $key = 'reports/'.now()->format('Y/m').'/'.Str::uuid()->toString().'.'.$kind;
        $stored = Storage::disk(config('documents.disk'))->putFileAs(dirname($key), $file, basename($key));
        if ($stored === false) {
            throw new \RuntimeException('Penyimpanan file gagal.');
        }

        return $key;
    }

    /** Nama asli hanya untuk ditampilkan dan nama unduhan. */
    private function safeName(string $name, string $kind): string
    {
        $base = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '_', pathinfo($name, PATHINFO_FILENAME)) ?: 'laporan';

        return mb_substr(trim($base), 0, 200).'.'.$kind;
    }
}
