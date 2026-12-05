<?php

namespace App\Http\Requests;

final class StorePreviousSchoolRecordRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'institution_name' => ['required', 'string', 'max:255'],
            'class_name' => ['required', 'string', 'max:120'],
            'academic_year' => ['nullable', 'string', 'max:100'],
            'examination_name' => ['nullable', 'string', 'max:160'],
            'result' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'document_id' => ['nullable', 'string', 'max:26'],
        ];
    }
}
