<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Institution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class EmployeeQuery
{
    public function build(Institution $institution, array $filters): Builder
    {
        $query = Employee::query()
            ->where('institution_id', $institution->id)
            ->with(['linkedUser', 'teachingAssignments.academicSession', 'teachingAssignments.academicClass'])
            ->orderBy('full_name')
            ->orderBy('id');

        if (isset($filters['q']) && trim($filters['q']) !== '') {
            $search = '%'.Str::lower(trim($filters['q'])).'%';
            $query->where(function (Builder $builder) use ($search): void {
                foreach (['full_name', 'employee_number', 'email', 'phone', 'department', 'designation'] as $column) {
                    $builder->orWhereRaw('LOWER(COALESCE('.$column.', \'\')) LIKE ?', [$search]);
                }
            });
        }

        foreach (['status', 'employee_type', 'employment_type', 'department'] as $filter) {
            if (isset($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        return $query;
    }
}
