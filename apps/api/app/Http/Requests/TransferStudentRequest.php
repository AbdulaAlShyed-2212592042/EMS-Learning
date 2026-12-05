<?php

namespace App\Http\Requests;

use App\Support\StudentAdmissionRules;

final class TransferStudentRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            ...StudentAdmissionRules::academicAssignment($this->institution()),
            'reason' => ['required', 'string', 'max:500'],
            'effective_date' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
