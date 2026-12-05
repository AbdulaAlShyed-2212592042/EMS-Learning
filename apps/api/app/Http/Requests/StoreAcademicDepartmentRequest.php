<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreAcademicDepartmentRequest extends TenantFormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('code') && $this->input('code') !== null) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('academic_departments', 'code')
                    ->where('institution_id', $this->institution()->id),
            ],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('academic_departments', 'name')
                    ->where('institution_id', $this->institution()->id),
            ],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
