<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreAcademicYearRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('academic_years', 'name')->where('institution_id', $this->institution()->id),
            ],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'status' => ['sometimes', Rule::in(['planned', 'active', 'closed', 'inactive'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateDates($validator);
        });
    }

    private function validateDates(Validator $validator): void
    {
        $startsOn = $this->input('starts_on');
        $endsOn = $this->input('ends_on');
        if (is_string($startsOn) && is_string($endsOn) && $endsOn < $startsOn) {
            $validator->errors()->add('ends_on', 'The end date must be on or after the start date.');
        }
    }
}
