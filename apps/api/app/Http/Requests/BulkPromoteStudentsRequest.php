<?php

namespace App\Http\Requests;

use App\Support\StudentAdmissionRules;
use Illuminate\Validation\Rule;

final class BulkPromoteStudentsRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $assignment = StudentAdmissionRules::academicAssignment($institution);

        return [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.student_id' => [
                'required',
                'string',
                'distinct',
                Rule::exists('students', 'public_id')->where('institution_id', $institution->id),
            ],
            'items.*.academic_session_id' => $assignment['academic_session_id'],
            'items.*.class_id' => $assignment['class_id'],
            'items.*.section_id' => $assignment['section_id'],
            'items.*.group_id' => $assignment['group_id'],
            'items.*.shift_id' => $assignment['shift_id'],
            'items.*.roll_number' => ['required', 'string', 'max:40'],
            'items.*.decision' => ['required', Rule::in(['promoted', 'repeated'])],
            'items.*.academic_result' => ['required', Rule::in(['passed', 'failed', 'not_assessed'])],
            'items.*.reason' => ['required', 'string', 'max:500'],
            'items.*.effective_on' => ['sometimes', 'date_format:Y-m-d'],
            'items.*.failed_subjects' => ['required_if:items.*.academic_result,failed', 'array', 'min:1', 'max:20'],
            'items.*.failed_subjects.*.subject_name' => ['required', 'string', 'max:160'],
            'items.*.failed_subjects.*.assessment_name' => ['required', 'string', 'max:160'],
            'items.*.failed_subjects.*.marks_obtained' => ['nullable', 'numeric', 'min:0'],
            'items.*.failed_subjects.*.marks_total' => ['nullable', 'numeric', 'gt:0'],
        ];
    }
}
