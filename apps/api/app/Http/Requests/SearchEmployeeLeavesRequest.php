<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class SearchEmployeeLeavesRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'employee_public_id' => [
                'nullable',
                'string',
                Rule::exists('employees', 'public_id')
                    ->where('institution_id', $this->institution()->id),
            ],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
