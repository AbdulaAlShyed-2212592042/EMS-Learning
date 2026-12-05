<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;
use Illuminate\Validation\Rule;

final class AttendanceReportRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();

        return [
            'scope' => ['required', Rule::in(['student', 'employee'])],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'academic_session_id' => [
                'sometimes',
                'required',
                'string',
                Rule::exists('academic_sessions', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'class_id' => [
                'sometimes',
                'required',
                'string',
                Rule::exists('academic_classes', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'section_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('academic_sections', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $from = \Illuminate\Support\Carbon::parse($this->validated('from'));
                $to = \Illuminate\Support\Carbon::parse($this->validated('to'));
                if ($to->lt($from)) {
                    $validator->errors()->add('to', 'The end date must be on or after the start date.');
                } elseif ($from->diffInDays($to) > 30) {
                    $validator->errors()->add('to', 'Attendance reports are limited to 31 calendar days.');
                }

                if ($this->validated('scope') === 'employee'
                    && ($this->filled('academic_session_id') || $this->filled('class_id') || $this->filled('section_id'))) {
                    $validator->errors()->add('scope', 'Academic filters are available only for student reports.');
                }

                if ($this->filled('section_id') && ! $this->filled('class_id')) {
                    $validator->errors()->add('class_id', 'A class is required when filtering by section.');
                }
            },
        ];
    }
}
