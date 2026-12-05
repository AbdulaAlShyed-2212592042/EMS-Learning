<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class StudentQuery
{
    public function build(Institution $institution, array $filters): Builder
    {
        $query = Student::query()
            ->where('institution_id', $institution->id)
            ->with([
                'guardians',
                'enrollments' => static fn ($enrollments) => $enrollments
                    ->whereIn('status', ['active', 'pending'])
                    ->with(['academicSession', 'academicClass', 'section', 'academicGroup', 'shift']),
            ])
            ->orderBy('full_name')
            ->orderBy('id');

        if (isset($filters['q']) && trim($filters['q']) !== '') {
            $search = '%'.Str::lower(trim($filters['q'])).'%';
            $query->where(function (Builder $builder) use ($search): void {
                $builder->whereRaw('LOWER(full_name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(student_number) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$search])
                    ->orWhereHas('guardians', static function (Builder $guardians) use ($search): void {
                        $guardians->whereRaw('LOWER(full_name) LIKE ?', [$search])
                            ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$search]);
                    });
            });
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        foreach ([
            'academic_session_id' => ['academicSession', 'academic_sessions'],
            'class_id' => ['academicClass', 'academic_classes'],
            'section_id' => ['section', 'academic_sections'],
        ] as $filter => [$relation, $table]) {
            if (isset($filters[$filter])) {
                $query->whereHas('enrollments.'.$relation, static function (Builder $related) use ($table, $filters, $filter): void {
                    $related->where($table.'.public_id', $filters[$filter]);
                });
            }
        }

        return $query;
    }
}
