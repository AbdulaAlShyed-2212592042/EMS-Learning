<?php

namespace App\Http\Requests;

use App\Models\AcademicGroup;
use Illuminate\Validation\Rule;

final class UpdateAcademicGroupRequest extends TenantFormRequest
{
    public function rules(): array
    {
        $institution = $this->institution();
        $record = AcademicGroup::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $this->route('group'))
            ->firstOrFail();

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('academic_groups', 'name')
                    ->where('institution_id', $institution->id)
                    ->ignore($record->id),
            ],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
