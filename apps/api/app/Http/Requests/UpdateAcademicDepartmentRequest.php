<?php

namespace App\Http\Requests;

use App\Models\AcademicDepartment;
use Illuminate\Validation\Rule;

final class UpdateAcademicDepartmentRequest extends TenantFormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('code') && $this->input('code') !== null) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $institution = $this->institution();
        $department = AcademicDepartment::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('department'))
            ->firstOrFail();

        return [
            'code' => [
                'sometimes',
                'nullable',
                'string',
                'max:40',
                Rule::unique('academic_departments', 'code')
                    ->where('institution_id', $institution->id)
                    ->ignore($department->id),
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:120',
                Rule::unique('academic_departments', 'name')
                    ->where('institution_id', $institution->id)
                    ->ignore($department->id),
            ],
            'name_bn' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
