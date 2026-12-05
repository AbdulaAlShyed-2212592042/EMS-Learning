<?php

namespace App\Http\Requests;

final class WithdrawStudentRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'effective_date' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
