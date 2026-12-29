<?php

namespace App\Http\Requests\Reports;

use App\Models\Report;
use Illuminate\Foundation\Http\FormRequest;

// FR-UPL-01, FR-UPL-06: metadata wajib terisi sebelum unggahan disimpan.
class StoreReportRequest extends FormRequest
{
    use UploadRules;

    public function authorize(): bool
    {
        return $this->user()->can('create', Report::class);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'project_name' => ['required', 'string', 'max:255'],
            'project_code' => ['required', 'string', 'max:64', 'regex:/^[\pL\pN][\pL\pN ._\/-]*$/u'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ] + $this->fileRules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['project_name' => 'nama proyek', 'project_code' => 'kode proyek', 'notes' => 'catatan', 'file' => 'file laporan'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $this->only('project_name', 'project_code', 'notes')));
    }
}
