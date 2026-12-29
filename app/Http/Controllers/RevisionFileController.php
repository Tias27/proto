<?php

namespace App\Http\Controllers;

use App\Models\ReportRevision;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SEC-06: file laporan hanya dikirim lewat controller setelah Policy memeriksa akses.
 * Tidak ada URL langsung ke storage; tautan memerlukan sesi pengguna yang berhak.
 */
class RevisionFileController extends Controller
{
    public function original(ReportRevision $revision, AuditLogger $audit): StreamedResponse|RedirectResponse
    {
        $report = $revision->report;
        Gate::authorize('view', $report);

        $file = $revision->file;
        $back = redirect()->route('reports.show', $report);

        if (! $file || $file->purged_at || ! $file->storage_key) {
            // FR-RET-02: file asli sudah dihapus sesuai kebijakan retensi.
            return $back->with('error', 'File asli revisi ini sudah tidak tersedia sesuai kebijakan retensi.');
        }

        $disk = Storage::disk(config('documents.disk'));
        if (! $disk->exists($file->storage_key)) {
            // ERR-11: status tidak berubah, Admin diberi tahu lewat log dan audit.
            Log::warning('File laporan tidak ditemukan di storage.', ['revision_id' => $revision->id, 'report_id' => $report->id]);
            $audit->log('file.missing', $file, reportId: $report->id);

            return $back->with('error', 'File laporan tidak ditemukan. Hubungi Admin.');
        }

        $audit->log('file.downloaded', $file, after: ['revision_no' => $revision->revision_no], reportId: $report->id);

        return $disk->download($file->storage_key, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
