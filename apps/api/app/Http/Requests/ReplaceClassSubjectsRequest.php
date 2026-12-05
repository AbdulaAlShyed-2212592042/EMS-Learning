<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class ReplaceClassSubjectsRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();

        return [
            'academic_session_id' => [
                'required',
                'string',
                Rule::exists('academic_sessions', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'subjects' => ['required', 'array', 'max:100'],
            'section_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('academic_sections', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'subjects.*.subject_public_id' => [
                'required',
                'string',
                'distinct',
                Rule::exists('academic_subjects', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'subjects.*.is_compulsory' => ['sometimes', 'boolean'],
            'subjects.*.credit_hours' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
        ];
    }
}
