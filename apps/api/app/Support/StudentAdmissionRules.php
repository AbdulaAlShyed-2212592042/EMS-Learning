<?php

namespace App\Support;

use App\Models\Institution;
use Illuminate\Validation\Rule;

final class StudentAdmissionRules
{
    public static function academicAssignment(Institution $institution): array
    {
        return [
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
            'group_id' => [
                'nullable',
                'string',
                Rule::exists('academic_groups', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'shift_id' => [
                'nullable',
                'string',
                Rule::exists('academic_shifts', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'roll_number' => ['required', 'string', 'max:40'],
        ];
    }

    public static function admission(Institution $institution): array
    {
        return [
            ...self::academicAssignment($institution),
            'student_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('students', 'student_number')
                    ->where('institution_id', $institution->id),
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'full_name_bn' => ['nullable', 'string', 'max:255'],
            'gender' => ['required', Rule::in(['female', 'male', 'other'])],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today'],
            'birth_registration_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('students', 'birth_registration_number')
                    ->where('institution_id', $institution->id),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:254'],
            'address' => ['nullable', 'string', 'max:1000'],
            'guardians' => ['nullable', 'array', 'max:5'],
            'guardians.*.full_name' => ['required', 'string', 'max:255'],
            'guardians.*.relationship' => ['required', 'string', 'max:50'],
            'guardians.*.phone' => ['nullable', 'string', 'max:40'],
            'guardians.*.email' => ['nullable', 'email', 'max:254'],
            'guardians.*.occupation' => ['nullable', 'string', 'max:120'],
            'guardians.*.address' => ['nullable', 'string', 'max:1000'],
            'guardians.*.is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
