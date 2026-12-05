<?php

namespace App\Support;

use App\Models\Institution;
use Illuminate\Validation\Rule;

final class EmployeeRules
{
    public const EMPLOYMENT_TYPES = ['permanent', 'contract', 'part_time', 'temporary'];

    public static function registration(Institution $institution): array
    {
        return [
            'employee_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('employees', 'employee_number')
                    ->where('institution_id', $institution->id),
            ],
            'employee_type' => ['required', Rule::in(['teacher', 'staff'])],
            'full_name' => ['required', 'string', 'max:255'],
            'full_name_bn' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', Rule::in(['female', 'male', 'other'])],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:254'],
            'address' => ['nullable', 'string', 'max:1000'],
            'department' => ['nullable', 'string', 'max:120'],
            'designation' => ['required', 'string', 'max:120'],
            'employment_type' => ['required', Rule::in(self::EMPLOYMENT_TYPES)],
            'joined_on' => ['required', 'date_format:Y-m-d'],
            'linked_user_public_id' => [
                'nullable',
                'string',
                Rule::exists('users', 'public_id'),
            ],
            'qualifications' => ['nullable', 'array', 'max:20'],
            'qualifications.*.qualification' => ['required', 'string', 'max:160'],
            'qualifications.*.field_of_study' => ['nullable', 'string', 'max:160'],
            'qualifications.*.institution_name' => ['nullable', 'string', 'max:180'],
            'qualifications.*.year_completed' => ['nullable', 'integer', 'min:1900', 'max:'.now()->year],
            'qualifications.*.result' => ['nullable', 'string', 'max:80'],
            ...self::teachingAssignments($institution),
        ];
    }

    public static function teachingAssignments(Institution $institution): array
    {
        return [
            'teaching_assignments' => ['nullable', 'array', 'max:50'],
            'teaching_assignments.*.academic_session_id' => [
                'required',
                'string',
                Rule::exists('academic_sessions', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'teaching_assignments.*.class_id' => [
                'required',
                'string',
                Rule::exists('academic_classes', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'teaching_assignments.*.section_id' => [
                'nullable',
                'string',
                Rule::exists('academic_sections', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'teaching_assignments.*.subject_public_id' => [
                'nullable',
                'string',
                Rule::exists('academic_subjects', 'public_id')
                    ->where('institution_id', $institution->id)
                    ->where('status', 'active'),
            ],
            'teaching_assignments.*.subject_name' => [
                'required_without:teaching_assignments.*.subject_public_id',
                'nullable',
                'string',
                'max:120',
            ],
            'teaching_assignments.*.starts_on' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
