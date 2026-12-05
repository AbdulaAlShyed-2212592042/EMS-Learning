<?php

namespace App\Http\Requests;

use App\Models\AcademicClass;
use App\Models\AcademicSection;
use Illuminate\Validation\Rule;

final class UpdateAcademicSectionRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $class = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('class'))
            ->firstOrFail();
        $section = AcademicSection::query()
            ->where('institution_id', $institution->id)
            ->where('class_id', $class->id)
            ->where('public_id', $this->route('section'))
            ->firstOrFail();

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('academic_sections', 'name')
                    ->where('institution_id', $institution->id)
                    ->where('class_id', $class->id)
                    ->ignore($section->id),
            ],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
