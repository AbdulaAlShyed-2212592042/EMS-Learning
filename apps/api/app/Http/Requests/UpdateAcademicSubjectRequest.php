<?php

namespace App\Http\Requests;

use App\Models\AcademicSubject;
use Illuminate\Validation\Rule;

final class UpdateAcademicSubjectRequest extends TenantFormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        $institution = $this->institution();
        $subject = AcademicSubject::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('subject'))
            ->firstOrFail();

        return [
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:40',
                Rule::unique('academic_subjects', 'code')
                    ->where('institution_id', $institution->id)
                    ->ignore($subject->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'name_bn' => ['sometimes', 'nullable', 'string', 'max:120'],
            'subject_type' => ['sometimes', Rule::in(['compulsory', 'optional', 'elective'])],
            'department_public_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('academic_departments', 'public_id')
                    ->where('institution_id', $institution->id),
            ],
            'credit_hours' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:1000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
