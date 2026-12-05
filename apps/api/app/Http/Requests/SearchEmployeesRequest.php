<?php

namespace App\Http\Requests;

use App\Support\EmployeeRules;
use Illuminate\Validation\Rule;

final class SearchEmployeesRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'resigned', 'terminated'])],
            'employee_type' => ['nullable', Rule::in(['teacher', 'staff'])],
            'employment_type' => ['nullable', Rule::in(EmployeeRules::EMPLOYMENT_TYPES)],
            'department' => ['nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
