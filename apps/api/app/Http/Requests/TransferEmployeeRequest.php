<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

final class TransferEmployeeRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'department' => ['sometimes', 'nullable', 'string', 'max:120'],
            'designation' => ['sometimes', 'nullable', 'string', 'max:120'],
            'employment_type' => ['sometimes', 'string', 'in:permanent,contract,part_time,temporary'],
            'effective_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $hasChange = collect(['department', 'designation', 'employment_type'])
                ->contains(fn (string $field): bool => trim((string) $this->input($field, '')) !== '');

            if (! $hasChange) {
                $validator->errors()->add('department', 'Provide at least one employment change.');
            }
        });
    }
}
