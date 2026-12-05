<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreClassTeacherAssignmentRequest extends TenantFormRequest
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
            'section_id' => [
                'nullable',
                'string',
                Rule::exists('academic_sections', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'employee_public_id' => [
                'required',
                'string',
                Rule::exists('employees', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'starts_on' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
