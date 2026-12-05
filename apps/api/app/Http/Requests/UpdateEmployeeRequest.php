<?php

namespace App\Http\Requests;

use App\Models\Employee;
use App\Support\EmployeeRules;
use Illuminate\Validation\Rule;

final class UpdateEmployeeRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $employee = Employee::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('employee'))
            ->firstOrFail();

        return [
            'full_name' => ['sometimes', 'required', 'string', 'max:255'],
            'full_name_bn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'gender' => ['sometimes', 'nullable', Rule::in(['female', 'male', 'other'])],
            'date_of_birth' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email', 'max:254'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'linked_user_public_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('users', 'public_id'),
            ],
            'qualifications' => ['sometimes', 'array', 'max:20'],
            'qualifications.*.qualification' => ['required', 'string', 'max:160'],
            'qualifications.*.field_of_study' => ['nullable', 'string', 'max:160'],
            'qualifications.*.institution_name' => ['nullable', 'string', 'max:180'],
            'qualifications.*.year_completed' => ['nullable', 'integer', 'min:1900', 'max:'.now()->year],
            'qualifications.*.result' => ['nullable', 'string', 'max:80'],
        ];
    }
}
