<?php

namespace App\Http\Requests;

final class ImportStudentsRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
        ];
    }
}
