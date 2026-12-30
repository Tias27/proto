<?php

namespace App\Http\Controllers;

use App\Models\FindingImage;
use App\Models\ReportRevision;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * DESIGN 11.2: pratinjau gambar bukti lewat controller (SEC-06, FR-RVW-02).
 * Varian `sanitized` tersedia setelah tahap sensor (FR-SAN-02); sebelum itu 404.
 */
class RevisionImageController extends Controller
{
    public function __invoke(ReportRevision $revision, FindingImage $image, string $variant): StreamedResponse
    {
        Gate::authorize('view', $revision->report);
        abort_unless($image->revision_id === $revision->id, 404);
        abort_if($image->purged_at !== null, 404); // FR-RET-02: sudah dihapus sesuai masa simpan

        $key = $variant === 'sanitized' ? $image->sanitized_storage_key : $image->storage_key;
        $disk = Storage::disk(config('documents.disk'));
        abort_unless($key && $disk->exists($key), 404);

        return $disk->response($key, null, [
            'Content-Type' => $image->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline',
            // Gambar dari dokumen yang diunggah: tidak boleh menjalankan apa pun bila dibuka langsung.
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'none'; sandbox",
        ]);
    }
}
