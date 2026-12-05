<?php

namespace App\Http\Requests;

final class DecideStudentScholarshipRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }
}
