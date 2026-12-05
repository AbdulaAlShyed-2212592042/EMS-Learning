<?php

namespace App\Http\Requests;

use App\Support\EmployeeRules;

final class StoreEmployeeRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return EmployeeRules::registration($this->institution());
    }
}
