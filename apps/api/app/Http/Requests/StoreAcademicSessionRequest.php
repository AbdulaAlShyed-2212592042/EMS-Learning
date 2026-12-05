<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreAcademicSessionRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'academic_year_id' => [
                'sometimes',
                'required',
                'string',
                Rule::exists('academic_years', 'public_id')
                    ->where('institution_id', $this->institution()->id),
            ],
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('academic_sessions', 'name')
                    ->where('institution_id', $this->institution()->id),
            ],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'status' => ['sometimes', Rule::in(['planned', 'active', 'closed', 'inactive'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $yearPublicId = $this->input('academic_year_id');
            if (! is_string($yearPublicId)) {
                return;
            }
            $year = \App\Models\AcademicYear::query()
                ->where('institution_id', $this->institution()->id)
                ->where('public_id', $yearPublicId)
                ->first();
            if ($year === null) {
                return;
            }
            $startsOn = $this->input('starts_on');
            $endsOn = $this->input('ends_on');
            if (is_string($startsOn) && is_string($endsOn) && (
                $startsOn < $year->starts_on->toDateString()
                || $endsOn > $year->ends_on->toDateString()
            )) {
                $validator->errors()->add('academic_year_id', 'The session dates must fall within the selected academic year.');
            }
        });
    }
}
