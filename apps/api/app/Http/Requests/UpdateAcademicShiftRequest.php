<?php

namespace App\Http\Requests;

use App\Models\AcademicShift;
use Illuminate\Validation\Rule;

final class UpdateAcademicShiftRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $record = AcademicShift::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('shift'))
            ->firstOrFail();

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('academic_shifts', 'name')
                    ->where('institution_id', $institution->id)
                    ->ignore($record->id),
            ],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
