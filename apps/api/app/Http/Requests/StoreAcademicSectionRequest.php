<?php

namespace App\Http\Requests;

use App\Models\AcademicClass;
use App\Models\AcademicSection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreAcademicSectionRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $institution = $this->institution();
            $class = AcademicClass::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $this->route('class'))
                ->first();

            if ($class !== null && AcademicSection::query()
                ->where('institution_id', $institution->id)
                ->where('class_id', $class->id)
                ->where('name', $this->input('name'))
                ->exists()) {
                $validator->errors()->add('name', 'This section already exists in the selected class.');
            }
        });
    }
}
