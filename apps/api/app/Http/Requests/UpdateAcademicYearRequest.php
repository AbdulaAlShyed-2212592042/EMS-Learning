<?php

namespace App\Http\Requests;

use App\Models\AcademicYear;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateAcademicYearRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $year = AcademicYear::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('year'))
            ->firstOrFail();

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('academic_years', 'name')
                    ->where('institution_id', $institution->id)
                    ->ignore($year->id),
            ],
            'starts_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['planned', 'active', 'closed', 'inactive'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $year = AcademicYear::query()
                ->where('institution_id', $this->institution()->id)
                ->where('public_id', $this->route('year'))
                ->first();
            if ($year === null) {
                return;
            }

            $startsOn = $this->input('starts_on', $year->starts_on->toDateString());
            $endsOn = $this->input('ends_on', $year->ends_on->toDateString());
            if (! is_string($startsOn) || ! is_string($endsOn) || $endsOn < $startsOn) {
                $validator->errors()->add('ends_on', 'The end date must be on or after the start date.');

                return;
            }
            if ($year->sessions()->where(function ($sessions) use ($startsOn, $endsOn): void {
                $sessions->where('starts_on', '<', $startsOn)->orWhere('ends_on', '>', $endsOn);
            })->exists()) {
                $validator->errors()->add('starts_on', 'The year range cannot exclude dates used by its sessions.');
            }
        });
    }
}
