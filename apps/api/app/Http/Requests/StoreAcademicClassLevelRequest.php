<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreAcademicClassLevelRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institutionId = $this->institution()->id;

        return [
            'code' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('academic_class_levels', 'code')->where('institution_id', $institutionId),
            ],
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('academic_class_levels', 'name')->where('institution_id', $institutionId),
            ],
            'name_bn' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
