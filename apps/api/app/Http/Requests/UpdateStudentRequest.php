<?php

namespace App\Http\Requests;

use App\Models\Student;
use Illuminate\Validation\Rule;

final class UpdateStudentRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $student = Student::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('student'))
            ->firstOrFail();

        return [
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'full_name_bn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'gender' => ['sometimes', 'required', Rule::in(['female', 'male', 'other'])],
            'date_of_birth' => ['sometimes', 'required', 'date_format:Y-m-d', 'before:today'],
            'birth_registration_number' => [
                'sometimes',
                'nullable',
                'string',
                'max:50',
                Rule::unique('students', 'birth_registration_number')
                    ->where('institution_id', $institution->id)
                    ->ignore($student->id),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email', 'max:254'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
