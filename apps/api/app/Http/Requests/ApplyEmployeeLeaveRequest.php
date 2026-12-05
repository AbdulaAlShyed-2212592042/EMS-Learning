<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class ApplyEmployeeLeaveRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'leave_type' => ['required', Rule::in(['annual', 'sick', 'parental', 'unpaid', 'other'])],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
