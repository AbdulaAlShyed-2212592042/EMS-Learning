<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreAcademicGroupRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('academic_groups', 'name')
                    ->where('institution_id', $this->institution()->id),
            ],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
