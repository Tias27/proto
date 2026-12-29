<?php

namespace App\Http\Requests\Reports;

/** Aturan file unggah bersama untuk laporan baru dan revisi (FR-UPL-02, SEC-04). */
trait UploadRules
{
    /** @return array<string, list<mixed>> */
    protected function fileRules(): array
    {
        return [
            // Batas ukuran diperiksa di server sebelum file disimpan. Isi file diperiksa FileInspector.
            'file' => ['required', 'file', 'max:'.(config('documents.max_upload_mb') * 1024)],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file laporan terlebih dahulu.',
            'file.uploaded' => 'Unggahan gagal. Silakan coba lagi.',
            'file.max' => 'Ukuran file melebihi batas '.config('documents.max_upload_mb').' MB.',
        ];
    }
}
