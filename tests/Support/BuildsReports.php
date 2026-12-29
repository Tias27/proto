<?php

namespace Tests\Support;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReportFile;
use App\Models\ReportRevision;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Membuat laporan langsung di database untuk pengujian akses dan daftar. */
trait BuildsReports
{
    protected function makeReport(User $owner, ReportStatus $status = ReportStatus::Queued, array $attrs = []): Report
    {
        $report = Report::create($attrs + [
            'owner_id' => $owner->id,
            'project_name' => 'Proyek '.Str::random(5),
            'project_code' => 'PRJ-'.random_int(100, 999),
            'status' => $status,
            'status_changed_at' => now(),
        ]);
        $this->addRevision($report, $owner);

        return $report->refresh();
    }

    protected function addRevision(Report $report, User $uploader, ?string $content = null): ReportRevision
    {
        $content ??= "%PDF-1.4\n".Str::random(16)."\n%%EOF\n";
        $sha = hash('sha256', $content);
        $key = 'reports/test/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($key, $content);

        $revision = ReportRevision::create([
            'report_id' => $report->id,
            'revision_no' => $report->latest_revision_no + 1,
            'previous_revision_id' => $report->current_revision_id,
            'uploaded_by' => $uploader->id,
            'sha256' => $sha,
            'processing_status' => 'queued',
        ]);
        ReportFile::create([
            'revision_id' => $revision->id, 'storage_key' => $key, 'original_name' => 'laporan.pdf',
            'size' => strlen($content), 'mime' => 'application/pdf', 'sha256' => $sha, 'kind' => 'pdf',
        ]);
        $report->forceFill(['current_revision_id' => $revision->id, 'latest_revision_no' => $revision->revision_no])->save();

        return $revision;
    }
}
