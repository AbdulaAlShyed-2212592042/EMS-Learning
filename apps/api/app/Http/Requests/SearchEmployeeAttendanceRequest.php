<?php

namespace App\Http\Requests;

final class SearchEmployeeAttendanceRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return ['attendance_date' => ['required', 'date_format:Y-m-d']];
    }
}
