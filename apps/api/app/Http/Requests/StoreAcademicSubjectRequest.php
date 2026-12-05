<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreAcademicSubjectRequest extends TenantFormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $institution = $this->institution();

        return [
            'code' => [
                'required',
                'string',
                'max:40',
                Rule::unique('academic_subjects', 'code')
                    ->where('institution_id', $institution->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'subject_type' => ['sometimes', Rule::in(['compulsory', 'optional', 'elective'])],
            'department_public_id' => [
                'nullable',
                'string',
                Rule::exists('academic_departments', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'credit_hours' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
