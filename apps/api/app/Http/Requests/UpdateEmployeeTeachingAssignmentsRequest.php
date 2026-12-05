<?php

namespace App\Http\Requests;

use App\Support\EmployeeRules;

final class UpdateEmployeeTeachingAssignmentsRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            ...EmployeeRules::teachingAssignments($this->institution()),
            'teaching_assignments' => ['required', 'array', 'max:50'],
        ];
    }
}
