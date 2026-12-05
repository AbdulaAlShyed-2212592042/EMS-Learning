<?php

namespace App\Http\Requests;

use App\Models\AcademicClass;
use Illuminate\Validation\Rule;

final class UpdateAcademicClassRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $class = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('class'))
            ->firstOrFail();

        return [
            'level_public_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('academic_class_levels', 'public_id')
                    ->where('institution_id', $institution->id)
                    ->where('status', 'active'),
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('academic_classes', 'name')
                    ->where('institution_id', $institution->id)
                    ->ignore($class->id),
            ],
            'level' => ['sometimes', 'nullable', 'string', 'max:50'],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
