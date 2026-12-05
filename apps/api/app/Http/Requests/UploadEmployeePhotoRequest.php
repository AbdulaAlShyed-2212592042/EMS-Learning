<?php

namespace App\Http\Requests;

final class UploadEmployeePhotoRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
