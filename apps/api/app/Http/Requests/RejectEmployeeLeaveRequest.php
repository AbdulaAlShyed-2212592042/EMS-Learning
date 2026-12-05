<?php

namespace App\Http\Requests;

final class RejectEmployeeLeaveRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
