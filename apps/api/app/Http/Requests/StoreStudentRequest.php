<?php

namespace App\Http\Requests;

use App\Support\StudentAdmissionRules;

final class StoreStudentRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return StudentAdmissionRules::admission($this->institution());
    }
}
