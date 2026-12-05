<?php

namespace App\Http\Requests;

use App\Models\AcademicClassLevel;
use Illuminate\Validation\Rule;

final class UpdateAcademicClassLevelRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $level = AcademicClassLevel::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('level'))
            ->firstOrFail();

        return [
            'code' => [
                'sometimes',
                'nullable',
                'string',
                'max:40',
                Rule::unique('academic_class_levels', 'code')
                    ->where('institution_id', $institution->id)
                    ->ignore($level->id),
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('academic_class_levels', 'name')
                    ->where('institution_id', $institution->id)
                    ->ignore($level->id),
            ],
            'name_bn' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
