<?php

namespace App\Http\Requests;

use App\Models\AcademicSession;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateAcademicSessionRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $session = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('session'))
            ->firstOrFail();

        return [
            'academic_year_id' => [
                'sometimes',
                'required',
                'string',
                Rule::exists('academic_years', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('academic_sessions', 'name')
                    ->where('institution_id', $institution->id)
                    ->ignore($session->id),
            ],
            'starts_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['planned', 'active', 'closed', 'inactive'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $session = AcademicSession::query()
                ->where('institution_id', $this->institution()->id)
                ->where('public_id', $this->route('session'))
                ->first();

            if ($session === null) {
                return;
            }

            $startsOn = $this->input('starts_on', $session->starts_on->toDateString());
            $endsOn = $this->input('ends_on', $session->ends_on->toDateString());
            if (is_string($startsOn) && is_string($endsOn) && $endsOn < $startsOn) {
                $validator->errors()->add('ends_on', 'The end date must be on or after the start date.');
            }
            $yearPublicId = $this->input('academic_year_id');
            $yearQuery = \App\Models\AcademicYear::query()
                ->where('institution_id', $this->institution()->id);
            $year = $yearPublicId === null
                ? $session->academicYear
                : $yearQuery->where('public_id', $yearPublicId)->first();
            if ($year !== null && (
                $startsOn < $year->starts_on->toDateString()
                || $endsOn > $year->ends_on->toDateString()
            )) {
                $validator->errors()->add('academic_year_id', 'The session dates must fall within the selected academic year.');
            }
        });
    }
}
