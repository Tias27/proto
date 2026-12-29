<?php

namespace App\Http\Requests\Reports;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

// FR-UPL-05: metadata inti terkunci; hanya file dan catatan revisi.
// Otorisasi dijalankan sebelum validasi: laporan milik orang lain menghasilkan 404, status salah 409.
class StoreRevisionRequest extends FormRequest
{
    use UploadRules;

    public function authorize(): Response
    {
        return Gate::inspect('uploadRevision', $this->route('report'));
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['notes' => ['nullable', 'string', 'max:2000']] + $this->fileRules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['notes' => 'catatan revisi', 'file' => 'file laporan'];
    }
}
