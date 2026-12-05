<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreStudentAttendanceRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();

        return [
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'academic_session_id' => [
                'required',
                'string',
                Rule::exists('academic_sessions', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'class_id' => [
                'required',
                'string',
                Rule::exists('academic_classes', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'section_id' => [
                'nullable',
                'string',
                Rule::exists('academic_sections', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'records' => ['required', 'array', 'min:1', 'max:1000'],
            'records.*.student_public_id' => [
                'required',
                'string',
                'distinct',
                Rule::exists('students', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'records.*.status' => ['required', Rule::in(['present', 'absent', 'late'])],
            'records.*.remarks' => ['nullable', 'string', 'max:500'],
        ];
    }
}
