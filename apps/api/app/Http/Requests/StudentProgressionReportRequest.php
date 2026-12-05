<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StudentProgressionReportRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'type' => [
                'required',
                Rule::in([
                    'promotions',
                    'repeated',
                    'transfers',
                    'withdrawals',
                    'readmissions',
                    'scholarships',
                ]),
            ],
            'q' => ['nullable', 'string', 'max:120'],
            'academic_session_id' => [
                'nullable',
                'string',
                Rule::exists('academic_sessions', 'public_id')
                    ->where('institution_id', $this->institution()->id),
            ],
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
