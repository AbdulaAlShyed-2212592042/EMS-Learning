<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class UploadEmployeeDocumentRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'category' => ['required', Rule::in(['identity', 'qualification', 'contract', 'other'])],
        ];
    }
}
