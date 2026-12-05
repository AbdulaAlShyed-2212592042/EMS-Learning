<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

final class InstitutionRegistrationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('admin_email');
        if (is_string($email)) {
            $this->merge(['admin_email' => Str::lower(trim($email))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'institution_name' => ['required', 'string', 'max:255'],
            'institution_type' => ['required', Rule::in(['school', 'college', 'madrasa'])],
            'institution_email' => ['nullable', 'email', 'max:254'],
            'institution_phone' => ['nullable', 'string', 'max:40'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'admin_password' => [
                'required',
                'string',
                'confirmed',
                Password::min(12)->letters()->mixedCase()->numbers(),
            ],
        ];
    }
}
