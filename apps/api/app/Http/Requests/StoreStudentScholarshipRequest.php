<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreStudentScholarshipRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'academic_session_id' => [
                'required',
                'string',
                Rule::exists('academic_sessions', 'public_id')
                    ->where('institution_id', $this->institution()->id),
            ],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(['merit', 'need_based', 'other'])],
            'amount_minor' => ['nullable', 'integer', 'min:1'],
            'percentage' => ['nullable', 'numeric', 'gt:0', 'lte:100'],
            'currency' => ['sometimes', Rule::in(['BDT'])],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $hasAmount = $this->filled('amount_minor');
            $hasPercentage = $this->filled('percentage');
            if ($hasAmount === $hasPercentage) {
                $validator->errors()->add('amount_minor', 'Provide either a fixed amount or a percentage.');
            }
        });
    }
}
