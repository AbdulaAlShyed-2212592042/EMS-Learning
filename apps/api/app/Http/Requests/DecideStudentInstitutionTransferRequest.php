<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class DecideStudentInstitutionTransferRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $accepting = $this->input('decision') === 'accept';
        $required = $accepting ? 'required' : 'nullable';

        return [
            'decision' => ['required', Rule::in(['accept', 'reject'])],
            'reason' => ['required', 'string', 'max:500'],
            'academic_session_id' => [
                $required,
                'string',
                Rule::exists('academic_sessions', 'public_id')
                    ->where('institution_id', $this->institution()->id),
            ],
            'class_id' => [
                $required,
                'string',
                Rule::exists('academic_classes', 'public_id')
                    ->where('institution_id', $this->institution()->id),
            ],
            'section_id' => [
                'nullable',
                'string',
                Rule::exists('academic_sections', 'public_id')
                    ->where('institution_id', $this->institution()->id),
            ],
            'group_id' => [
                'nullable',
                'string',
                Rule::exists('academic_groups', 'public_id')
                    ->where('institution_id', $this->institution()->id),
            ],
            'shift_id' => [
                'nullable',
                'string',
                Rule::exists('academic_shifts', 'public_id')
                    ->where('institution_id', $this->institution()->id),
            ],
            'roll_number' => [$required, 'string', 'max:40'],
        ];
    }
}
