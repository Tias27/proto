<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Documents\InvalidDocument;
use App\Services\Reports\ReportUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Respons unggahan bersama untuk laporan baru dan revisi.
 * XHR (upload.js) menerima JSON format DESIGN 11.1; tanpa JavaScript, form biasa menerima redirect.
 */
trait RespondsToUpload
{
    /**
     * Periksa isi file lalu cek duplikat. Mengembalikan info file, atau respons yang harus dikirim.
     *
     * @return array{0: ?array, 1: JsonResponse|RedirectResponse|null}
     */
    protected function inspectUpload(Request $request, ReportUploadService $service, UploadedFile $file, ?int $exceptReportId = null): array
    {
        try {
            $info = $service->inspect($file);
        } catch (InvalidDocument $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        if (! $request->boolean('confirm_duplicate')) {
            $dups = $service->findDuplicates($info['sha256'], $request->user(), $exceptReportId);
            if ($dups['own'] || $dups['others']) {
                return [null, $this->duplicateResponse($request, $dups, $info['sha256'])];
            }
        }

        return [$info, null];
    }

    /** FR-UPL-04: peringatan duplikat; pengguna tetap dapat melanjutkan. */
    private function duplicateResponse(Request $request, array $dups, string $sha256): JsonResponse|RedirectResponse
    {
        $message = 'File yang sama sudah pernah diunggah.';
        if ($request->expectsJson()) {
            return response()->json(['data' => null, 'error' => [
                'code' => 'DUPLICATE',
                'message' => $message,
                'sha256' => $sha256,
                'reports' => $dups['own'],
                'others' => $dups['others'],
            ]], 409);
        }

        return back()->withInput($request->except('file'))
            ->with('duplicates', $dups + ['sha256' => $sha256])
            ->withErrors(['file' => $message.' Pilih file kembali dan centang konfirmasi untuk tetap mengunggah.']);
    }

    protected function uploaded(Request $request, string $redirect, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['data' => ['redirect' => $redirect], 'error' => null], 201);
        }

        return redirect($redirect)->with('success', $message);
    }
}
