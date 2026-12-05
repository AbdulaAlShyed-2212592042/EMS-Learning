<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReplaceClassSubjectsRequest;
use App\Http\Requests\StoreAcademicDepartmentRequest;
use App\Http\Requests\StoreAcademicSubjectRequest;
use App\Http\Requests\StoreClassTeacherAssignmentRequest;
use App\Http\Requests\SearchAcademicStructureRequest;
use App\Http\Requests\UpdateAcademicDepartmentRequest;
use App\Http\Requests\UpdateAcademicSubjectRequest;
use App\Models\AcademicClass;
use App\Models\AcademicClassSubject;
use App\Models\AcademicClassTeacherAssignment;
use App\Models\AcademicDepartment;
use App\Models\AcademicSession;
use App\Models\AcademicSubject;
use App\Models\AcademicSection;
use App\Models\Employee;
use App\Models\Institution;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class AcademicCatalogController
{
    public function departments(SearchAcademicStructureRequest $request): JsonResponse
    {
        $query = AcademicDepartment::query()
            ->where('institution_id', $this->institution($request)->id)
            ->orderBy('name');
        if ($request->validated('status') !== null) {
            $query->where('status', $request->validated('status'));
        }
        if ($request->validated('q') !== null) {
            $term = '%'.$request->validated('q').'%';
            $query->where(fn ($builder) => $builder
                ->where('name', 'ilike', $term)
                ->orWhere('code', 'ilike', $term));
        }
        $paginator = $query->paginate((int) $request->validated('per_page', 25))->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (AcademicDepartment $department): array => $this->departmentSummary($department))
                ->values(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function storeDepartment(
        StoreAcademicDepartmentRequest $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $department = AcademicDepartment::query()->create([
            ...$request->validated(),
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution($request)->id,
        ]);
        $auditLogger->record(
            'academic.department_created',
            $request->user(),
            $this->institution($request),
            $department,
            ['code' => $department->code],
            $request,
        );

        return response()->json(['data' => $this->departmentSummary($department)], 201);
    }

    public function updateDepartment(
        UpdateAcademicDepartmentRequest $request,
        string $department,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $record = AcademicDepartment::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $department)
            ->firstOrFail();
        $record->fill($request->validated())->save();
        $auditLogger->record(
            'academic.department_updated',
            $request->user(),
            $institution,
            $record,
            ['fields' => array_keys($request->validated())],
            $request,
        );

        return response()->json(['data' => $this->departmentSummary($record)]);
    }

    public function subjects(SearchAcademicStructureRequest $request): JsonResponse
    {
        $query = AcademicSubject::query()
            ->where('institution_id', $this->institution($request)->id)
            ->with('department:id,public_id,name')
            ->orderBy('name');
        if ($request->validated('status') !== null) {
            $query->where('status', $request->validated('status'));
        }
        if ($request->validated('q') !== null) {
            $term = '%'.$request->validated('q').'%';
            $query->where(fn ($builder) => $builder
                ->where('name', 'ilike', $term)
                ->orWhere('code', 'ilike', $term));
        }
        $paginator = $query->paginate((int) $request->validated('per_page', 25))->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (AcademicSubject $subject): array => $this->subjectSummary($subject))
                ->values(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function storeSubject(
        StoreAcademicSubjectRequest $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $data = $request->validated();
        $departmentId = $this->departmentId($institution, $data['department_public_id'] ?? null);
        $subject = AcademicSubject::query()->create([
            ...collect($data)->except('department_public_id')->all(),
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'department_id' => $departmentId,
            'subject_type' => $data['subject_type'] ?? 'compulsory',
        ])->load('department:id,public_id,name');
        $auditLogger->record(
            'academic.subject_created',
            $request->user(),
            $institution,
            $subject,
            ['code' => $subject->code, 'subject_type' => $subject->subject_type],
            $request,
        );

        return response()->json(['data' => $this->subjectSummary($subject)], 201);
    }

    public function updateSubject(
        UpdateAcademicSubjectRequest $request,
        string $subject,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $record = AcademicSubject::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $subject)
            ->firstOrFail();
        $data = $request->validated();
        $changes = collect($data)->except('department_public_id')->all();
        if (array_key_exists('department_public_id', $data)) {
            $changes['department_id'] = $this->departmentId($institution, $data['department_public_id']);
        }
        $record->fill($changes)->save();
        $record->load('department:id,public_id,name');
        $auditLogger->record(
            'academic.subject_updated',
            $request->user(),
            $institution,
            $record,
            ['fields' => array_keys($data)],
            $request,
        );

        return response()->json(['data' => $this->subjectSummary($record)]);
    }

    public function replaceClassSubjects(
        ReplaceClassSubjectsRequest $request,
        string $class,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $academicClass = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $class)
            ->firstOrFail();
        $session = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $request->validated('academic_session_id'))
            ->firstOrFail();
        $section = null;
        if ($request->validated('section_id') !== null) {
            $section = AcademicSection::query()
                ->where('institution_id', $institution->id)
                ->where('class_id', $academicClass->id)
                ->where('public_id', $request->validated('section_id'))
                ->where('status', 'active')
                ->first();
            if ($section === null) {
                throw ValidationException::withMessages([
                    'section_id' => ['Choose an active section belonging to this class.'],
                ]);
            }
        }
        if ($academicClass->status !== 'active'
            || in_array($session->status, ['closed', 'inactive'], true)
            || in_array($session->academicYear->status, ['closed', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'academic_session_id' => ['Class subjects can only be updated for an active class and open academic session.'],
            ]);
        }
        $startsOn = now()->toDateString();

        $assignments = DB::transaction(function () use (
            $request,
            $institution,
            $academicClass,
            $session,
            $section,
            $startsOn,
            $auditLogger,
        ): Collection {
            $currentAssignments = AcademicClassSubject::query()
                ->where('institution_id', $institution->id)
                ->where('academic_session_id', $session->id)
                ->where('class_id', $academicClass->id)
                ->whereNull('ends_on');
            $section === null
                ? $currentAssignments->whereNull('section_id')
                : $currentAssignments->where('section_id', $section->id);
            $currentAssignments->lockForUpdate()->update(['ends_on' => $startsOn, 'updated_at' => now()]);

            foreach ($request->validated('subjects') as $subjectData) {
                $subject = AcademicSubject::query()
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $subjectData['subject_public_id'])
                    ->where('status', 'active')
                    ->firstOrFail();
                AcademicClassSubject::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'academic_session_id' => $session->id,
                    'class_id' => $academicClass->id,
                    'section_id' => $section?->id,
                    'subject_id' => $subject->id,
                    'is_compulsory' => $subjectData['is_compulsory'] ?? true,
                    'credit_hours' => $subjectData['credit_hours'] ?? $subject->credit_hours,
                    'starts_on' => $startsOn,
                ]);
            }

            $auditLogger->record(
                'academic.class_subjects_updated',
                $request->user(),
                $institution,
                $academicClass,
                [
                    'academic_session_id' => $session->public_id,
                    'section_id' => $section?->public_id,
                    'subject_count' => count($request->validated('subjects')),
                ],
                $request,
            );

            return AcademicClassSubject::query()
                ->where('institution_id', $institution->id)
                ->where('academic_session_id', $session->id)
                ->where('class_id', $academicClass->id)
                ->whereNull('ends_on')
                ->when($section === null, fn ($query) => $query->whereNull('section_id'))
                ->when($section !== null, fn ($query) => $query->where('section_id', $section->id))
                ->with(['subject:id,public_id,code,name'])
                ->with('section:id,public_id,name')
                ->orderBy('id')
                ->get();
        });

        return response()->json([
            'data' => $assignments->map(static fn (AcademicClassSubject $assignment): array => [
                'id' => $assignment->public_id,
                'subject' => [
                    'id' => $assignment->subject->public_id,
                    'code' => $assignment->subject->code,
                    'name' => $assignment->subject->name,
                ],
                'section' => $assignment->section === null ? null : [
                    'id' => $assignment->section->public_id,
                    'name' => $assignment->section->name,
                ],
                'is_compulsory' => $assignment->is_compulsory,
                'credit_hours' => $assignment->credit_hours,
            ])->values(),
        ]);
    }

    public function assignClassTeacher(
        StoreClassTeacherAssignmentRequest $request,
        string $class,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $academicClass = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $class)
            ->firstOrFail();
        $session = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $request->validated('academic_session_id'))
            ->firstOrFail();
        if ($academicClass->status !== 'active'
            || in_array($session->status, ['closed', 'inactive'], true)
            || in_array($session->academicYear->status, ['closed', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'academic_session_id' => ['Class teacher assignments require an active class and open academic session.'],
            ]);
        }
        $employee = Employee::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $request->validated('employee_public_id'))
            ->firstOrFail();
        if ($employee->employee_type !== 'teacher' || $employee->status !== 'active') {
            throw ValidationException::withMessages([
                'employee_public_id' => ['Choose an active teacher in this institution.'],
            ]);
        }

        $section = null;
        if ($request->validated('section_id') !== null) {
            $section = AcademicSection::query()
                ->where('institution_id', $institution->id)
                ->where('class_id', $academicClass->id)
                ->where('public_id', $request->validated('section_id'))
                ->where('status', 'active')
                ->first();
            if ($section === null) {
                throw ValidationException::withMessages([
                    'section_id' => ['The selected section must belong to this class.'],
                ]);
            }
        }

        $startsOn = $request->validated('starts_on', now()->toDateString());
        $assignment = DB::transaction(function () use (
            $request,
            $institution,
            $academicClass,
            $session,
            $employee,
            $section,
            $startsOn,
            $auditLogger,
        ): AcademicClassTeacherAssignment {
            $query = AcademicClassTeacherAssignment::query()
                ->where('institution_id', $institution->id)
                ->where('academic_session_id', $session->id)
                ->where('class_id', $academicClass->id)
                ->whereNull('ends_on');
            $section === null
                ? $query->whereNull('section_id')
                : $query->where('section_id', $section->id);
            $current = $query->lockForUpdate()->first();
            if ($current !== null && $startsOn <= $current->starts_on->toDateString()) {
                throw ValidationException::withMessages([
                    'starts_on' => ['The new class-teacher assignment must start after the current assignment.'],
                ]);
            }
            if ($current !== null) {
                $current->forceFill([
                    'ends_on' => \Illuminate\Support\Carbon::parse($startsOn)->subDay()->toDateString(),
                ])->save();
            }

            $assignment = AcademicClassTeacherAssignment::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'academic_session_id' => $session->id,
                'class_id' => $academicClass->id,
                'section_id' => $section?->id,
                'employee_id' => $employee->id,
                'starts_on' => $startsOn,
                'assigned_by' => $request->user()->id,
            ]);
            $auditLogger->record(
                'academic.class_teacher_assigned',
                $request->user(),
                $institution,
                $assignment,
                [
                    'class_id' => $academicClass->public_id,
                    'section_id' => $section?->public_id,
                    'teacher_id' => $employee->public_id,
                ],
                $request,
            );

            return $assignment->load(['academicSession', 'academicClass', 'section', 'employee']);
        });

        return response()->json([
            'data' => [
                'id' => $assignment->public_id,
                'academic_session' => [
                    'id' => $assignment->academicSession->public_id,
                    'name' => $assignment->academicSession->name,
                ],
                'class' => [
                    'id' => $assignment->academicClass->public_id,
                    'name' => $assignment->academicClass->name,
                ],
                'section' => $assignment->section === null
                    ? null
                    : [
                        'id' => $assignment->section->public_id,
                        'name' => $assignment->section->name,
                    ],
                'teacher' => [
                    'id' => $assignment->employee->public_id,
                    'employee_number' => $assignment->employee->employee_number,
                    'full_name' => $assignment->employee->full_name,
                ],
                'starts_on' => $assignment->starts_on->toDateString(),
            ],
        ], 201);
    }

    private function departmentId(Institution $institution, ?string $publicId): ?int
    {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        return AcademicDepartment::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $publicId)
            ->where('status', 'active')
            ->firstOrFail()
            ->id;
    }

    private function departmentSummary(AcademicDepartment $department): array
    {
        return [
            'id' => $department->public_id,
            'code' => $department->code,
            'name' => $department->name,
            'name_bn' => $department->name_bn,
            'status' => $department->status,
        ];
    }

    private function subjectSummary(AcademicSubject $subject): array
    {
        return [
            'id' => $subject->public_id,
            'code' => $subject->code,
            'name' => $subject->name,
            'name_bn' => $subject->name_bn,
            'subject_type' => $subject->subject_type,
            'credit_hours' => $subject->credit_hours,
            'status' => $subject->status,
            'department' => $subject->department === null
                ? null
                : [
                    'id' => $subject->department->public_id,
                    'name' => $subject->department->name,
                ],
        ];
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }

    private function paginationMeta(\Illuminate\Contracts\Pagination\LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
