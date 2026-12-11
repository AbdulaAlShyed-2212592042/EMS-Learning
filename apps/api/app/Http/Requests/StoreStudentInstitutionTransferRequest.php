<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreStudentInstitutionTransferRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'destination_institution_id' => [
                'required',
                'string',
                Rule::exists('institutions', 'public_id')->where('status', 'active'),
            ],
            'consentor_name' => ['required', 'string', 'max:255'],
            'consented_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
