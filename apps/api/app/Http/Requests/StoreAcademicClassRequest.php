<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreAcademicClassRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'level_public_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('academic_class_levels', 'public_id')
                    ->where('institution_id', $this->institution()->id)
                    ->where('status', 'active'),
            ],
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('academic_classes', 'name')
                    ->where('institution_id', $this->institution()->id),
            ],
            'level' => ['nullable', 'string', 'max:50'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
