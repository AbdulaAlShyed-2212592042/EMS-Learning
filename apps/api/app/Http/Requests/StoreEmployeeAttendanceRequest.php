<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class StoreEmployeeAttendanceRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();

        return [
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'records' => ['required', 'array', 'min:1', 'max:1000'],
            'records.*.employee_public_id' => [
                'required',
                'string',
                'distinct',
                Rule::exists('employees', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'records.*.status' => ['required', Rule::in(['present', 'absent', 'late'])],
            'records.*.remarks' => ['nullable', 'string', 'max:500'],
        ];
    }
}
