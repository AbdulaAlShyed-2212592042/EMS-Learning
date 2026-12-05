<?php

namespace App\Http\Requests;

final class EmployeeLifecycleRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'effective_on' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
