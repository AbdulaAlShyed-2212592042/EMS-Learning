<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAcademicClassRequest;
use App\Http\Requests\StoreAcademicGroupRequest;
use App\Http\Requests\StoreAcademicSectionRequest;
use App\Http\Requests\StoreAcademicSessionRequest;
use App\Http\Requests\StoreAcademicShiftRequest;
use App\Http\Requests\UpdateAcademicClassRequest;
use App\Http\Requests\UpdateAcademicSectionRequest;
use App\Http\Requests\UpdateAcademicSessionRequest;
use App\Models\AcademicClassSubject;
use App\Models\AcademicClassTeacherAssignment;
use App\Models\AcademicClass;
use App\Models\AcademicClassLevel;
use App\Models\AcademicDepartment;
use App\Models\AcademicGroup;
use App\Models\AcademicSection;
use App\Models\AcademicSession;
use App\Models\AcademicShift;
use App\Models\AcademicSubject;
use App\Models\AcademicYear;
use App\Models\Institution;
use App\Http\Requests\SearchAcademicStructureRequest;
use App\Http\Requests\StoreAcademicClassLevelRequest;
use App\Http\Requests\StoreAcademicYearRequest;
use App\Http\Requests\TenantFormRequest;
use App\Http\Requests\UpdateAcademicClassLevelRequest;
use App\Http\Requests\UpdateAcademicGroupRequest;
use App\Http\Requests\UpdateAcademicShiftRequest;
use App\Http\Requests\UpdateAcademicYearRequest;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AcademicStructureController
{
    public function index(Request $request): JsonResponse
    {
        $institution = $this->institution($request);

        return response()->json([
            'data' => [
                'academic_years' => AcademicYear::query()
                    ->where('institution_id', $institution->id)
                    ->orderByDesc('starts_on')
                    ->get(['public_id', 'name', 'starts_on', 'ends_on', 'status'])
                    ->map(fn (AcademicYear $year): array => $this->yearSummary($year)),
                'class_levels' => AcademicClassLevel::query()
                    ->where('institution_id', $institution->id)
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get(['public_id', 'code', 'name', 'name_bn', 'sort_order', 'status'])
                    ->map(static fn (AcademicClassLevel $level): array => [
                        'id' => $level->public_id,
                        'code' => $level->code,
                        'name' => $level->name,
                        'name_bn' => $level->name_bn,
                        'sort_order' => $level->sort_order,
                        'status' => $level->status,
                    ]),
                'sessions' => AcademicSession::query()
                    ->where('institution_id', $institution->id)
                    ->with('academicYear:id,public_id,name')
                    ->orderByDesc('starts_on')
                    ->get(['public_id', 'academic_year_id', 'name', 'starts_on', 'ends_on', 'status'])
                    ->map(static fn (AcademicSession $session): array => [
                        'id' => $session->public_id,
                        'name' => $session->name,
                        'starts_on' => $session->starts_on->toDateString(),
                        'ends_on' => $session->ends_on->toDateString(),
                        'status' => $session->status,
                        'academic_year' => [
                            'id' => $session->academicYear->public_id,
                            'name' => $session->academicYear->name,
                        ],
                    ]),
                'classes' => AcademicClass::query()
                    ->where('institution_id', $institution->id)
                    ->with([
                        'academicLevel:id,public_id,code,name,name_bn,sort_order,status',
                        'sections' => fn ($query) => $query->orderBy('name'),
                    ])
                    ->orderBy('name')
                    ->get(['id', 'public_id', 'name', 'level', 'academic_level_id', 'capacity', 'status'])
                    ->map(static fn (AcademicClass $class): array => [
                        'id' => $class->public_id,
                        'name' => $class->name,
                        'level' => $class->level,
                        'academic_level' => $class->academicLevel === null ? null : [
                            'id' => $class->academicLevel->public_id,
                            'name' => $class->academicLevel->name,
                            'name_bn' => $class->academicLevel->name_bn,
                            'sort_order' => $class->academicLevel->sort_order,
                            'status' => $class->academicLevel->status,
                        ],
                        'capacity' => $class->capacity,
                        'status' => $class->status,
                        'sections' => $class->sections->map(static fn (AcademicSection $section): array => [
                            'id' => $section->public_id,
                            'name' => $section->name,
                            'capacity' => $section->capacity,
                            'status' => $section->status,
                        ])->values(),
                    ]),
                'groups' => AcademicGroup::query()
                    ->where('institution_id', $institution->id)
                    ->orderBy('name')
                    ->get(['public_id', 'name', 'status'])
                    ->map(static fn (AcademicGroup $group): array => [
                        'id' => $group->public_id,
                        'name' => $group->name,
                        'status' => $group->status,
                    ]),
                'shifts' => AcademicShift::query()
                    ->where('institution_id', $institution->id)
                    ->orderBy('name')
                    ->get(['public_id', 'name', 'status'])
                    ->map(static fn (AcademicShift $shift): array => [
                        'id' => $shift->public_id,
                        'name' => $shift->name,
                        'status' => $shift->status,
                    ]),
                'departments' => AcademicDepartment::query()
                    ->where('institution_id', $institution->id)
                    ->orderBy('name')
                    ->get(['public_id', 'code', 'name', 'name_bn', 'status'])
                    ->map(static fn (AcademicDepartment $department): array => [
                        'id' => $department->public_id,
                        'code' => $department->code,
                        'name' => $department->name,
                        'name_bn' => $department->name_bn,
                        'status' => $department->status,
                    ]),
                'subjects' => AcademicSubject::query()
                    ->where('institution_id', $institution->id)
                    ->with('department:id,public_id,name')
                    ->orderBy('name')
                    ->get()
                    ->map(static fn (AcademicSubject $subject): array => [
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
                    ]),
                'class_subjects' => AcademicClassSubject::query()
                    ->where('institution_id', $institution->id)
                    ->whereNull('ends_on')
                    ->with([
                        'academicSession:id,public_id,name',
                        'academicClass:id,public_id,name',
                        'section:id,public_id,name',
                        'subject:id,public_id,code,name',
                    ])
                    ->orderBy('academic_session_id')
                    ->orderBy('class_id')
                    ->get()
                    ->map(static fn (AcademicClassSubject $assignment): array => [
                        'id' => $assignment->public_id,
                        'academic_session' => [
                            'id' => $assignment->academicSession->public_id,
                            'name' => $assignment->academicSession->name,
                        ],
                        'class' => [
                            'id' => $assignment->academicClass->public_id,
                            'name' => $assignment->academicClass->name,
                        ],
                        'section' => $assignment->section === null ? null : [
                            'id' => $assignment->section->public_id,
                            'name' => $assignment->section->name,
                        ],
                        'subject' => [
                            'id' => $assignment->subject->public_id,
                            'code' => $assignment->subject->code,
                            'name' => $assignment->subject->name,
                        ],
                        'is_compulsory' => $assignment->is_compulsory,
                        'credit_hours' => $assignment->credit_hours,
                    ]),
                'class_teacher_assignments' => AcademicClassTeacherAssignment::query()
                    ->where('institution_id', $institution->id)
                    ->whereNull('ends_on')
                    ->with([
                        'academicSession:id,public_id,name',
                        'academicClass:id,public_id,name',
                        'section:id,public_id,name',
                        'employee:id,public_id,employee_number,full_name',
                    ])
                    ->orderBy('academic_session_id')
                    ->orderBy('class_id')
                    ->get()
                    ->map(static fn (AcademicClassTeacherAssignment $assignment): array => [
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
                    ]),
            ],
        ]);
    }

    public function years(SearchAcademicStructureRequest $request): JsonResponse
    {
        $institution = $this->institution($request);
        $query = AcademicYear::query()->where('institution_id', $institution->id)
            ->withCount('sessions')
            ->orderByDesc('starts_on');
        if ($request->validated('status') !== null) {
            $query->where('status', $request->validated('status'));
        }
        if ($request->validated('q') !== null) {
            $query->where('name', 'ilike', '%'.$request->validated('q').'%');
        }

        $paginator = $query->paginate((int) $request->validated('per_page', 25))->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (AcademicYear $year): array => $this->yearSummary($year) + [
                    'session_count' => $year->sessions_count,
                ])->values(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function storeYear(StoreAcademicYearRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $this->institution($request);
        $year = AcademicYear::query()->create([
            ...$request->validated(),
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'status' => $request->validated('status', 'planned'),
        ]);
        $auditLogger->record('academic.year_created', $request->user(), $institution, $year, [], $request);

        return response()->json(['data' => $this->yearSummary($year)], 201);
    }

    public function updateYear(
        UpdateAcademicYearRequest $request,
        string $year,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $record = AcademicYear::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $year)
            ->firstOrFail();
        $record->fill($request->validated())->save();
        $auditLogger->record(
            'academic.year_updated',
            $request->user(),
            $institution,
            $record,
            ['fields' => array_keys($request->validated())],
            $request,
        );

        return response()->json(['data' => $this->yearSummary($record)]);
    }

    public function classLevels(SearchAcademicStructureRequest $request): JsonResponse
    {
        $query = AcademicClassLevel::query()
            ->where('institution_id', $this->institution($request)->id)
            ->withCount('classes')
            ->orderBy('sort_order')
            ->orderBy('name');
        if ($request->validated('status') !== null) {
            $query->where('status', $request->validated('status'));
        }
        if ($request->validated('q') !== null) {
            $term = '%'.$request->validated('q').'%';
            $query->where(fn (Builder $builder) => $builder
                ->where('name', 'ilike', $term)
                ->orWhere('code', 'ilike', $term));
        }

        $paginator = $query->paginate((int) $request->validated('per_page', 25))->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(static fn (AcademicClassLevel $level): array => [
                    'id' => $level->public_id,
                    'code' => $level->code,
                    'name' => $level->name,
                    'name_bn' => $level->name_bn,
                    'sort_order' => $level->sort_order,
                    'status' => $level->status,
                    'class_count' => $level->classes_count,
                ])->values(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function storeClassLevel(
        StoreAcademicClassLevelRequest $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $level = AcademicClassLevel::query()->create([
            ...$request->validated(),
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'status' => $request->validated('status', 'active'),
        ]);
        $auditLogger->record(
            'academic.class_level_created',
            $request->user(),
            $institution,
            $level,
            [],
            $request,
        );

        return response()->json(['data' => $this->classLevelSummary($level)], 201);
    }

    public function updateClassLevel(
        UpdateAcademicClassLevelRequest $request,
        string $level,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $record = AcademicClassLevel::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $level)
            ->firstOrFail();
        $record->fill($request->validated())->save();
        $auditLogger->record(
            'academic.class_level_updated',
            $request->user(),
            $institution,
            $record,
            ['fields' => array_keys($request->validated())],
            $request,
        );

        return response()->json(['data' => $this->classLevelSummary($record)]);
    }

    public function sessions(SearchAcademicStructureRequest $request): JsonResponse
    {
        $institution = $this->institution($request);
        $query = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->with('academicYear:id,public_id,name')
            ->orderByDesc('starts_on');
        if ($request->validated('status') !== null) {
            $query->where('status', $request->validated('status'));
        }
        if ($request->validated('q') !== null) {
            $query->where('name', 'ilike', '%'.$request->validated('q').'%');
        }
        if ($request->validated('academic_year_id') !== null) {
            $yearId = AcademicYear::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $request->validated('academic_year_id'))
                ->value('id');
            $query->where('academic_year_id', $yearId);
        }

        $paginator = $query->paginate((int) $request->validated('per_page', 25))->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (AcademicSession $session): array => $this->sessionSummary($session))
                ->values(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function classes(SearchAcademicStructureRequest $request): JsonResponse
    {
        $institution = $this->institution($request);
        $query = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->with([
                'academicLevel:id,public_id,code,name,name_bn,sort_order,status',
                'sections' => fn ($sections) => $sections->orderBy('name'),
            ])
            ->withCount(['enrollments as active_enrollment_count' => fn ($enrollments) => $enrollments
                ->where('status', 'active')])
            ->orderBy('name');
        if ($request->validated('status') !== null) {
            $query->where('status', $request->validated('status'));
        }
        if ($request->validated('q') !== null) {
            $term = '%'.$request->validated('q').'%';
            $query->where(fn (Builder $builder) => $builder
                ->where('name', 'ilike', $term)
                ->orWhere('level', 'ilike', $term)
                ->orWhereHas('academicLevel', fn ($levels) => $levels
                    ->where('name', 'ilike', $term)->orWhere('code', 'ilike', $term)));
        }
        if ($request->validated('level_id') !== null) {
            $query->whereHas('academicLevel', fn ($levels) => $levels
                ->where('public_id', $request->validated('level_id')));
        }
        if ($request->validated('academic_session_id') !== null) {
            $sessionId = AcademicSession::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $request->validated('academic_session_id'))
                ->value('id');
            $query->whereHas('enrollments', fn ($enrollments) => $enrollments->where('academic_session_id', $sessionId));
        }
        if ($request->validated('academic_year_id') !== null) {
            $yearId = AcademicYear::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $request->validated('academic_year_id'))
                ->value('id');
            $query->whereHas('enrollments.academicSession', fn ($sessions) => $sessions->where('academic_year_id', $yearId));
        }

        $paginator = $query->paginate((int) $request->validated('per_page', 25))->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (AcademicClass $class): array => $this->classSummary($class))
                ->values(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function enrollmentReport(SearchAcademicStructureRequest $request): JsonResponse
    {
        $institution = $this->institution($request);
        $query = DB::table('student_enrollments as enrollments')
            ->join('academic_classes as classes', 'classes.id', '=', 'enrollments.class_id')
            ->leftJoin('academic_sections as sections', 'sections.id', '=', 'enrollments.section_id')
            ->where('enrollments.institution_id', $institution->id)
            ->whereIn('enrollments.status', ['active', 'pending']);
        if ($request->validated('academic_year_id') !== null) {
            $yearId = AcademicYear::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $request->validated('academic_year_id'))
                ->value('id');
            $query->whereExists(fn ($sessions) => $sessions->selectRaw('1')
                ->from('academic_sessions')
                ->whereColumn('academic_sessions.id', 'enrollments.academic_session_id')
                ->where('academic_sessions.academic_year_id', $yearId));
        }
        if ($request->validated('academic_session_id') !== null) {
            $sessionId = AcademicSession::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $request->validated('academic_session_id'))
                ->value('id');
            $query->where('enrollments.academic_session_id', $sessionId);
        }
        if ($request->validated('class_id') !== null) {
            $classId = AcademicClass::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $request->validated('class_id'))
                ->value('id');
            $query->where('enrollments.class_id', $classId);
        }

        $rows = $query
            ->select([
                'classes.public_id as class_id',
                'classes.name as class_name',
                'classes.capacity as class_capacity',
                'sections.public_id as section_id',
                'sections.name as section_name',
                'sections.capacity as section_capacity',
            ])
            ->selectRaw("COUNT(*) FILTER (WHERE enrollments.status = 'active') AS active_count")
            ->selectRaw("COUNT(*) FILTER (WHERE enrollments.status = 'pending') AS pending_count")
            ->groupBy(
                'classes.public_id',
                'classes.name',
                'classes.capacity',
                'sections.public_id',
                'sections.name',
                'sections.capacity',
            )
            ->orderBy('classes.name')
            ->orderBy('sections.name')
            ->get();

        return response()->json([
            'data' => $rows->map(static fn (object $row): array => [
                'class' => ['id' => $row->class_id, 'name' => $row->class_name],
                'section' => $row->section_id === null
                    ? null
                    : ['id' => $row->section_id, 'name' => $row->section_name],
                'capacity' => $row->section_capacity
                    ?? ($row->section_id === null ? $row->class_capacity : null),
                'active_enrollment_count' => (int) $row->active_count,
                'pending_admission_count' => (int) $row->pending_count,
                'available_capacity' => $row->section_capacity === null
                    && ($row->section_id !== null || $row->class_capacity === null)
                    ? null
                    : max(0, (int) ($row->section_capacity ?? $row->class_capacity) - (int) $row->active_count),
            ])->values(),
            'meta' => [
                'active_enrollment_count' => (int) $rows->sum('active_count'),
                'pending_admission_count' => (int) $rows->sum('pending_count'),
                'group_count' => $rows->count(),
            ],
        ]);
    }

    public function updateSession(
        UpdateAcademicSessionRequest $request,
        string $session,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $record = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $session)
            ->firstOrFail();
        $data = $request->validated();
        if (array_key_exists('academic_year_id', $data)) {
            $data['academic_year_id'] = AcademicYear::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $data['academic_year_id'])
                ->firstOrFail()
                ->id;
        }
        $record->fill($data)->save();
        $auditLogger->record(
            'academic.session_updated',
            $request->user(),
            $institution,
            $record,
            ['fields' => array_keys($request->validated())],
            $request,
        );

        return response()->json(['data' => $this->sessionSummary($record)]);
    }

    public function storeSession(
        StoreAcademicSessionRequest $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $data = $request->validated();
        $year = isset($data['academic_year_id'])
            ? AcademicYear::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $data['academic_year_id'])
                ->firstOrFail()
            : AcademicYear::query()
                ->where('institution_id', $institution->id)
                ->where('name', $data['name'])
                ->first();
        if ($year === null) {
            $year = AcademicYear::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'name' => $data['name'],
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'status' => $data['status'] ?? 'planned',
            ]);
        }
        if ($year->status === 'inactive'
            || ($year->status === 'closed' && ($data['status'] ?? 'planned') !== 'closed')
            || $data['starts_on'] < $year->starts_on->toDateString()
            || $data['ends_on'] > $year->ends_on->toDateString()) {
            throw ValidationException::withMessages([
                'academic_year_id' => ['Choose an open academic year that contains the session dates.'],
            ]);
        }
        unset($data['academic_year_id']);
        $session = AcademicSession::query()->create([
            ...$data,
            'academic_year_id' => $year->id,
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'status' => $data['status'] ?? 'planned',
        ]);
        $auditLogger->record(
            'academic.session_created',
            $request->user(),
            $institution,
            $session,
            [],
            $request,
        );

        return response()->json(['data' => $this->sessionSummary($session)], 201);
    }

    public function storeClass(
        StoreAcademicClassRequest $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $data = $request->validated();
        $level = $this->resolveClassLevel($institution, $data);
        unset($data['level_public_id']);
        $data['academic_level_id'] = $level?->id;
        if ($level !== null) {
            $data['level'] = $level->name;
        }
        $class = AcademicClass::query()->create([
            ...$data,
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'status' => $data['status'] ?? 'active',
        ]);
        $auditLogger->record('academic.class_created', $request->user(), $institution, $class, [], $request);

        return response()->json(['data' => $this->classSummary($class->load('academicLevel'))], 201);
    }

    public function updateClass(
        UpdateAcademicClassRequest $request,
        string $class,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $record = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $class)
            ->firstOrFail();
        $data = $request->validated();
        if (array_key_exists('capacity', $data) && $data['capacity'] !== null) {
            $activeEnrollments = $record->enrollments()->whereIn('status', ['active', 'pending'])->count();
            if ($data['capacity'] < $activeEnrollments) {
                throw ValidationException::withMessages([
                    'capacity' => ['Capacity cannot be lower than current active and pending enrollments.'],
                ]);
            }
        }
        $level = $this->resolveClassLevel($institution, $data, $record);
        if (array_key_exists('level_public_id', $data)) {
            unset($data['level_public_id']);
            $data['academic_level_id'] = $level?->id;
            $data['level'] = $level?->name;
        } elseif (array_key_exists('level', $data)) {
            $data['academic_level_id'] = $level?->id;
        }
        $record->fill($data)->save();
        $auditLogger->record(
            'academic.class_updated',
            $request->user(),
            $institution,
            $record,
            ['fields' => array_keys($request->validated())],
            $request,
        );

        return response()->json(['data' => $this->classSummary($record->load('academicLevel'))]);
    }

    public function storeSection(
        StoreAcademicSectionRequest $request,
        string $class,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $academicClass = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $class)
            ->firstOrFail();
        if ($academicClass->status !== 'active') {
            throw ValidationException::withMessages([
                'class_id' => ['Sections can only be added to an active class.'],
            ]);
        }
        $section = $academicClass->sections()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            ...$request->validated(),
            'status' => $request->validated('status', 'active'),
        ]);
        $auditLogger->record('academic.section_created', $request->user(), $institution, $section, [], $request);

        return response()->json([
            'data' => [
                'id' => $section->public_id,
                'name' => $section->name,
                'class_id' => $academicClass->public_id,
                'capacity' => $section->capacity,
            ],
        ], 201);
    }

    public function updateSection(
        UpdateAcademicSectionRequest $request,
        string $class,
        string $section,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $academicClass = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $class)
            ->firstOrFail();
        $record = $academicClass->sections()
            ->where('public_id', $section)
            ->firstOrFail();
        $data = $request->validated();
        if (array_key_exists('capacity', $data) && $data['capacity'] !== null) {
            $enrollments = $record->enrollments()->whereIn('status', ['active', 'pending'])->count();
            if ($data['capacity'] < $enrollments) {
                throw ValidationException::withMessages([
                    'capacity' => ['Capacity cannot be lower than current active and pending enrollments.'],
                ]);
            }
        }
        $record->fill($data)->save();
        $auditLogger->record(
            'academic.section_updated',
            $request->user(),
            $institution,
            $record,
            ['fields' => array_keys($request->validated())],
            $request,
        );

        return response()->json([
            'data' => [
                'id' => $record->public_id,
                'name' => $record->name,
                'class_id' => $academicClass->public_id,
                'capacity' => $record->capacity,
                'status' => $record->status,
            ],
        ]);
    }

    public function storeGroup(
        StoreAcademicGroupRequest $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $group = AcademicGroup::query()->create([
            ...$request->validated(),
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'status' => $request->validated('status', 'active'),
        ]);
        $auditLogger->record('academic.group_created', $request->user(), $institution, $group, [], $request);

        return response()->json(['data' => ['id' => $group->public_id, 'name' => $group->name]], 201);
    }

    public function storeShift(
        StoreAcademicShiftRequest $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $shift = AcademicShift::query()->create([
            ...$request->validated(),
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'status' => $request->validated('status', 'active'),
        ]);
        $auditLogger->record('academic.shift_created', $request->user(), $institution, $shift, [], $request);

        return response()->json(['data' => ['id' => $shift->public_id, 'name' => $shift->name]], 201);
    }

    public function updateGroup(
        UpdateAcademicGroupRequest $request,
        string $group,
        AuditLogger $auditLogger,
    ): JsonResponse {
        return $this->updateNamedAcademicItem($request, AcademicGroup::class, $group, 'group', $auditLogger);
    }

    public function updateShift(
        UpdateAcademicShiftRequest $request,
        string $shift,
        AuditLogger $auditLogger,
    ): JsonResponse {
        return $this->updateNamedAcademicItem($request, AcademicShift::class, $shift, 'shift', $auditLogger);
    }

    private function updateNamedAcademicItem(
        TenantFormRequest $request,
        string $modelClass,
        string $publicId,
        string $type,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $record = $modelClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $publicId)
            ->firstOrFail();
        $record->fill($request->validated())->save();
        $auditLogger->record(
            "academic.{$type}_updated",
            $request->user(),
            $institution,
            $record,
            ['fields' => array_keys($request->validated())],
            $request,
        );

        return response()->json([
            'data' => [
                'id' => $record->public_id,
                'name' => $record->name,
                'status' => $record->status,
            ],
        ]);
    }

    private function resolveClassLevel(
        Institution $institution,
        array $data,
        ?AcademicClass $currentClass = null,
    ): ?AcademicClassLevel {
        if (array_key_exists('level_public_id', $data)) {
            if ($data['level_public_id'] === null || $data['level_public_id'] === '') {
                return null;
            }

            return AcademicClassLevel::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $data['level_public_id'])
                ->where('status', 'active')
                ->firstOrFail();
        }

        if (array_key_exists('level', $data)) {
            $name = trim((string) $data['level']);
            if ($name === '') {
                return null;
            }
            $level = AcademicClassLevel::query()->firstOrCreate(
                ['institution_id' => $institution->id, 'name' => $name],
                ['public_id' => (string) Str::ulid(), 'status' => 'active'],
            );
            if ($level->status !== 'active') {
                throw ValidationException::withMessages([
                    'level' => ['Choose an active class level.'],
                ]);
            }

            return $level;
        }

        return $currentClass?->academicLevel;
    }

    private function yearSummary(AcademicYear $year): array
    {
        return [
            'id' => $year->public_id,
            'name' => $year->name,
            'starts_on' => $year->starts_on->toDateString(),
            'ends_on' => $year->ends_on->toDateString(),
            'status' => $year->status,
        ];
    }

    private function classLevelSummary(AcademicClassLevel $level): array
    {
        return [
            'id' => $level->public_id,
            'code' => $level->code,
            'name' => $level->name,
            'name_bn' => $level->name_bn,
            'sort_order' => $level->sort_order,
            'status' => $level->status,
        ];
    }

    private function classSummary(AcademicClass $class): array
    {
        return [
            'id' => $class->public_id,
            'name' => $class->name,
            'level' => $class->level,
            'academic_level' => $class->academicLevel === null
                ? null
                : $this->classLevelSummary($class->academicLevel),
            'capacity' => $class->capacity,
            'status' => $class->status,
            'active_enrollment_count' => $class->active_enrollment_count ?? null,
            'sections' => $class->relationLoaded('sections')
                ? $class->sections->map(static fn (AcademicSection $section): array => [
                    'id' => $section->public_id,
                    'name' => $section->name,
                    'capacity' => $section->capacity,
                    'status' => $section->status,
                ])->values()
                : [],
        ];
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

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }

    private function sessionSummary(AcademicSession $session): array
    {
        $session->loadMissing('academicYear:id,public_id,name');

        return [
            'id' => $session->public_id,
            'name' => $session->name,
            'starts_on' => $session->starts_on->toDateString(),
            'ends_on' => $session->ends_on->toDateString(),
            'status' => $session->status,
            'academic_year' => [
                'id' => $session->academicYear->public_id,
                'name' => $session->academicYear->name,
            ],
        ];
    }
}
