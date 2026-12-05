<?php

namespace App\Http\Requests;

use App\Support\StudentAdmissionRules;
use Illuminate\Validation\Rule;

final class PromoteStudentRequest extends TenantFormRequest
{
    public function rules(): array
    {
        return [
            ...StudentAdmissionRules::academicAssignment($this->institution()),
            'decision' => ['required', Rule::in(['promoted', 'repeated'])],
            'academic_result' => ['required', Rule::in(['passed', 'failed', 'not_assessed'])],
            'reason' => ['required', 'string', 'max:500'],
            'effective_on' => ['sometimes', 'date_format:Y-m-d'],
            'failed_subjects' => ['required_if:academic_result,failed', 'array', 'min:1', 'max:20'],
            'failed_subjects.*.subject_name' => ['required', 'string', 'max:160'],
            'failed_subjects.*.assessment_name' => ['required', 'string', 'max:160'],
            'failed_subjects.*.marks_obtained' => ['nullable', 'numeric', 'min:0'],
            'failed_subjects.*.marks_total' => ['nullable', 'numeric', 'gt:0'],
        ];
    }
}
