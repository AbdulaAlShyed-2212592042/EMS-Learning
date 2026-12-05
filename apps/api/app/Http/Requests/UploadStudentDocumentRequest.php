<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class UploadStudentDocumentRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'category' => [
                'required',
                Rule::in([
                    'admission_form',
                    'birth_certificate',
                    'previous_academic_record',
                    'other',
                ]),
            ],
        ];
    }
}
