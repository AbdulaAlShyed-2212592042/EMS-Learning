<?php

namespace App\Http\Requests;

use App\Models\Institution;
use Illuminate\Validation\Rule;

final class SearchStudentsRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();

        return [
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['pending', 'admitted', 'rejected', 'withdrawn'])],
            'academic_session_id' => [
                'nullable',
                'string',
                Rule::exists('academic_sessions', 'public_id')->where('institution_id', $institution->id),
            ],
            'class_id' => [
                'nullable',
                'string',
                Rule::exists('academic_classes', 'public_id')->where('institution_id', $institution->id),
            ],
            'section_id' => [
                'nullable',
                'string',
                Rule::exists('academic_sections', 'public_id')->where('institution_id', $institution->id),
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
