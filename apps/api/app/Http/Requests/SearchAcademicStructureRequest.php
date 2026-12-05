<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class SearchAcademicStructureRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institutionId = $this->institution()->id;

        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', Rule::in(['planned', 'active', 'closed', 'inactive'])],
            'academic_year_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('academic_years', 'public_id')->where('institution_id', $institutionId),
            ],
            'academic_session_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('academic_sessions', 'public_id')->where('institution_id', $institutionId),
            ],
            'level_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('academic_class_levels', 'public_id')->where('institution_id', $institutionId),
            ],
            'class_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('academic_classes', 'public_id')->where('institution_id', $institutionId),
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
