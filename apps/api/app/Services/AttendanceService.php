<?php

namespace App\Services;

use App\Models\AcademicClass;
use App\Models\AcademicSection;
use App\Models\AcademicSession;
use App\Models\Employee;
use App\Models\EmployeeAttendanceRecord;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentAttendanceRecord;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AttendanceService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function studentRoster(Institution $institution, array $filters): array
    {
        [$session, $class, $section] = $this->academicContext($institution, $filters);
        $date = $filters['attendance_date'];
        $this->ensureSessionContainsDate($session, $date);

        $enrollments = $this->enrollmentQuery(
            $institution,
            $session,
            $class,
            $section,
            $date,
        )->with(['student:id,public_id,student_number,full_name,full_name_bn'])
            ->orderBy('roll_number')
            ->orderBy('id')
            ->get();
        $attendance = StudentAttendanceRecord::query()
            ->where('institution_id', $institution->id)
            ->whereIn('enrollment_id', $enrollments->pluck('id'))
            ->whereDate('attendance_date', $date)
            ->get()
            ->keyBy('enrollment_id');

        return [
            'data' => $enrollments->map(static function (StudentEnrollment $enrollment) use ($attendance): array {
                $record = $attendance->get($enrollment->id);

                return [
                    'student_id' => $enrollment->student->public_id,
                    'student_number' => $enrollment->student->student_number,
                    'full_name' => $enrollment->student->full_name,
                    'full_name_bn' => $enrollment->student->full_name_bn,
                    'enrollment_id' => $enrollment->public_id,
                    'roll_number' => $enrollment->roll_number,
                    'status' => $record?->status,
                    'remarks' => $record?->remarks,
                ];
            })->values(),
            'meta' => [
                'attendance_date' => $date,
                'session' => ['id' => $session->public_id, 'name' => $session->name],
                'class' => ['id' => $class->public_id, 'name' => $class->name],
                'section' => $section === null
                    ? null
                    : ['id' => $section->public_id, 'name' => $section->name],
                'total' => $enrollments->count(),
                'marked' => $attendance->count(),
            ],
        ];
    }

    public function recordStudents(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): array {
        [$session, $class, $section] = $this->academicContext($institution, $data);
        $date = $data['attendance_date'];
        $this->ensureSessionContainsDate($session, $date);

        return DB::transaction(function () use (
            $institution,
            $actor,
            $data,
            $request,
            $session,
            $class,
            $section,
            $date,
        ): array {
            $results = [];
            foreach ($data['records'] as $index => $item) {
                $student = Student::query()
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $item['student_public_id'])
                    ->firstOrFail();
                $enrollment = $this->enrollmentQuery(
                    $institution,
                    $session,
                    $class,
                    $section,
                    $date,
                )
                    ->where('student_id', $student->id)
                    ->lockForUpdate()
                    ->orderByDesc('started_on')
                    ->orderByDesc('id')
                    ->first();

                if ($enrollment === null) {
                    throw ValidationException::withMessages([
                        "records.{$index}.student_public_id" => [
                            'The selected student does not have an enrollment in this class and session on this date.',
                        ],
                    ]);
                }

                $record = StudentAttendanceRecord::query()
                    ->where('institution_id', $institution->id)
                    ->where('enrollment_id', $enrollment->id)
                    ->whereDate('attendance_date', $date)
                    ->lockForUpdate()
                    ->first();
                $previousStatus = $record?->status;
                $previousRemarks = $record?->remarks;
                $remarks = $item['remarks'] ?? null;

                if ($record === null) {
                    $record = StudentAttendanceRecord::query()->create([
                        'public_id' => (string) Str::ulid(),
                        'institution_id' => $institution->id,
                        'student_id' => $student->id,
                        'enrollment_id' => $enrollment->id,
                        'attendance_date' => $date,
                        'status' => $item['status'],
                        'remarks' => $remarks,
                        'recorded_by' => $actor->id,
                        'updated_by' => $actor->id,
                    ]);
                } else {
                    $record->forceFill([
                        'status' => $item['status'],
                        'remarks' => $remarks,
                        'updated_by' => $actor->id,
                    ])->save();
                }

                if ($previousStatus !== $item['status'] || $previousRemarks !== $remarks) {
                    $this->auditLogger->record(
                        $previousStatus === null ? 'attendance.student_marked' : 'attendance.student_updated',
                        $actor,
                        $institution,
                        $record,
                        [
                            'attendance_date' => $date,
                            'from_status' => $previousStatus,
                            'to_status' => $item['status'],
                            'remarks_changed' => $previousRemarks !== $remarks,
                        ],
                        $request,
                    );
                }
                $results[] = [
                    'student_id' => $student->public_id,
                    'attendance_date' => $date,
                    'status' => $record->status,
                    'remarks' => $record->remarks,
                ];
            }

            $this->auditLogger->record(
                'attendance.student_batch_saved',
                $actor,
                $institution,
                $class,
                [
                    'attendance_date' => $date,
                    'session_id' => $session->public_id,
                    'section_id' => $section?->public_id,
                    'record_count' => count($results),
                ],
                $request,
            );

            return ['data' => $results, 'meta' => ['recorded' => count($results)]];
        });
    }

    public function employeeRoster(Institution $institution, string $date): array
    {
        $employees = $this->employeesAtDate($institution, $date)
            ->orderBy('employee_number')
            ->orderBy('id')
            ->get(['id', 'public_id', 'employee_number', 'full_name', 'full_name_bn', 'designation']);
        $attendance = EmployeeAttendanceRecord::query()
            ->where('institution_id', $institution->id)
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereDate('attendance_date', $date)
            ->get()
            ->keyBy('employee_id');

        return [
            'data' => $employees->map(static function (Employee $employee) use ($attendance): array {
                $record = $attendance->get($employee->id);

                return [
                    'employee_id' => $employee->public_id,
                    'employee_number' => $employee->employee_number,
                    'full_name' => $employee->full_name,
                    'full_name_bn' => $employee->full_name_bn,
                    'designation' => $employee->designation,
                    'status' => $record?->status,
                    'remarks' => $record?->remarks,
                ];
            })->values(),
            'meta' => [
                'attendance_date' => $date,
                'total' => $employees->count(),
                'marked' => $attendance->count(),
            ],
        ];
    }

    public function recordEmployees(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): array {
        $date = $data['attendance_date'];

        return DB::transaction(function () use ($institution, $actor, $data, $request, $date): array {
            $results = [];
            foreach ($data['records'] as $index => $item) {
                $employee = $this->employeesAtDate($institution, $date)
                    ->where('public_id', $item['employee_public_id'])
                    ->lockForUpdate()
                    ->first();
                if ($employee === null) {
                    throw ValidationException::withMessages([
                        "records.{$index}.employee_public_id" => [
                            'The selected employee was not employed on this date.',
                        ],
                    ]);
                }

                $record = EmployeeAttendanceRecord::query()
                    ->where('institution_id', $institution->id)
                    ->where('employee_id', $employee->id)
                    ->whereDate('attendance_date', $date)
                    ->lockForUpdate()
                    ->first();
                $previousStatus = $record?->status;
                $previousRemarks = $record?->remarks;
                $remarks = $item['remarks'] ?? null;
                if ($record === null) {
                    $record = EmployeeAttendanceRecord::query()->create([
                        'public_id' => (string) Str::ulid(),
                        'institution_id' => $institution->id,
                        'employee_id' => $employee->id,
                        'attendance_date' => $date,
                        'status' => $item['status'],
                        'remarks' => $remarks,
                        'recorded_by' => $actor->id,
                        'updated_by' => $actor->id,
                    ]);
                } else {
                    $record->forceFill([
                        'status' => $item['status'],
                        'remarks' => $remarks,
                        'updated_by' => $actor->id,
                    ])->save();
                }

                if ($previousStatus !== $item['status'] || $previousRemarks !== $remarks) {
                    $this->auditLogger->record(
                        $previousStatus === null ? 'attendance.employee_marked' : 'attendance.employee_updated',
                        $actor,
                        $institution,
                        $record,
                        [
                            'attendance_date' => $date,
                            'from_status' => $previousStatus,
                            'to_status' => $item['status'],
                            'remarks_changed' => $previousRemarks !== $remarks,
                        ],
                        $request,
                    );
                }
                $results[] = [
                    'employee_id' => $employee->public_id,
                    'attendance_date' => $date,
                    'status' => $record->status,
                    'remarks' => $record->remarks,
                ];
            }

            $this->auditLogger->record(
                'attendance.employee_batch_saved',
                $actor,
                $institution,
                $institution,
                ['attendance_date' => $date, 'record_count' => count($results)],
                $request,
            );

            return ['data' => $results, 'meta' => ['recorded' => count($results)]];
        });
    }

    public function report(Institution $institution, array $filters): array
    {
        $from = $filters['from'];
        $to = $filters['to'];

        if ($filters['scope'] === 'employee') {
            $base = EmployeeAttendanceRecord::query()
                ->where('institution_id', $institution->id)
                ->whereBetween('attendance_date', [$from, $to]);
            $counts = (clone $base)
                ->selectRaw('attendance_date, status, COUNT(*) AS count')
                ->groupBy('attendance_date', 'status')
                ->orderBy('attendance_date')
                ->get()
                ->map(static fn (object $row): array => [
                    'date' => Carbon::parse($row->attendance_date)->toDateString(),
                    'status' => $row->status,
                    'count' => (int) $row->count,
                ]);
            $absent = (clone $base)->where('status', 'absent')
                ->with('employee:id,public_id,employee_number,full_name,full_name_bn')
                ->orderBy('attendance_date')
                ->orderBy('employee_id')
                ->paginate(100)
                ->through(static fn (EmployeeAttendanceRecord $record): array => [
                    'date' => $record->attendance_date->toDateString(),
                    'employee_id' => $record->employee->public_id,
                    'employee_number' => $record->employee->employee_number,
                    'full_name' => $record->employee->full_name,
                    'full_name_bn' => $record->employee->full_name_bn,
                ]);
        } else {
            $base = StudentAttendanceRecord::query()
                ->where('institution_id', $institution->id)
                ->whereBetween('attendance_date', [$from, $to]);
            foreach (['academic_session_id' => AcademicSession::class, 'class_id' => AcademicClass::class] as $filter => $model) {
                if (isset($filters[$filter])) {
                    $record = $model::query()
                        ->where('institution_id', $institution->id)
                        ->where('public_id', $filters[$filter])
                        ->firstOrFail();
                    $column = $filter === 'academic_session_id' ? 'academic_session_id' : 'class_id';
                    $base->whereHas('enrollment', fn (Builder $query) => $query->where($column, $record->id));
                }
            }
            if (isset($filters['section_id'])) {
                $section = AcademicSection::query()
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $filters['section_id'])
                    ->firstOrFail();
                if (isset($filters['class_id'])) {
                    $classId = AcademicClass::query()
                        ->where('institution_id', $institution->id)
                        ->where('public_id', $filters['class_id'])
                        ->value('id');
                    if ($section->class_id !== $classId) {
                        throw ValidationException::withMessages([
                            'section_id' => ['The selected section must belong to the selected class.'],
                        ]);
                    }
                }
                $base->whereHas('enrollment', fn (Builder $query) => $query->where('section_id', $section->id));
            }
            $counts = (clone $base)
                ->selectRaw('attendance_date, status, COUNT(*) AS count')
                ->groupBy('attendance_date', 'status')
                ->orderBy('attendance_date')
                ->get()
                ->map(static fn (object $row): array => [
                    'date' => Carbon::parse($row->attendance_date)->toDateString(),
                    'status' => $row->status,
                    'count' => (int) $row->count,
                ]);
            $absent = (clone $base)->where('status', 'absent')
                ->with([
                    'student:id,public_id,student_number,full_name,full_name_bn',
                    'enrollment.academicClass:id,public_id,name',
                    'enrollment.section:id,public_id,name',
                ])
                ->orderBy('attendance_date')
                ->orderBy('student_id')
                ->paginate(100)
                ->through(static fn (StudentAttendanceRecord $record): array => [
                    'date' => $record->attendance_date->toDateString(),
                    'student_id' => $record->student->public_id,
                    'student_number' => $record->student->student_number,
                    'full_name' => $record->student->full_name,
                    'full_name_bn' => $record->student->full_name_bn,
                    'class' => $record->enrollment->academicClass->name,
                    'section' => $record->enrollment->section?->name,
                    'roll_number' => $record->enrollment->roll_number,
                ]);
        }

        return [
            'data' => [
                'scope' => $filters['scope'],
                'from' => $from,
                'to' => $to,
                'summary' => $counts,
                'absent' => [
                    'data' => $absent->items(),
                    'meta' => [
                        'current_page' => $absent->currentPage(),
                        'last_page' => $absent->lastPage(),
                        'per_page' => $absent->perPage(),
                        'total' => $absent->total(),
                    ],
                ],
            ],
        ];
    }

    public function personalAttendance(Institution $institution, User $actor): array
    {
        $guardianStudentIds = DB::table('student_guardians')
            ->join('guardians', 'guardians.id', '=', 'student_guardians.guardian_id')
            ->where('student_guardians.institution_id', $institution->id)
            ->whereRaw('LOWER(guardians.email) = LOWER(?)', [$actor->email])
            ->pluck('student_guardians.student_id');
        $studentIds = Student::query()
            ->where('institution_id', $institution->id)
            ->where(function ($query) use ($actor, $guardianStudentIds): void {
                $query->whereRaw('LOWER(email) = LOWER(?)', [$actor->email])
                    ->orWhereIn('id', $guardianStudentIds);
            })
            ->pluck('id');

        if ($studentIds->isEmpty()) {
            return ['data' => []];
        }

        $records = StudentAttendanceRecord::query()
            ->where('institution_id', $institution->id)
            ->whereIn('student_id', $studentIds)
            ->whereDate('attendance_date', '>=', today()->subDays(90))
            ->with(['student:id,public_id,student_number,full_name', 'enrollment.academicClass:id,name', 'enrollment.section:id,name'])
            ->orderByDesc('attendance_date')
            ->orderBy('student_id')
            ->limit(200)
            ->get()
            ->map(static fn (StudentAttendanceRecord $record): array => [
                'date' => $record->attendance_date->toDateString(),
                'student' => [
                    'id' => $record->student->public_id,
                    'student_number' => $record->student->student_number,
                    'name' => $record->student->full_name,
                ],
                'class' => $record->enrollment->academicClass->name,
                'section' => $record->enrollment->section?->name,
                'roll_number' => $record->enrollment->roll_number,
                'status' => $record->status,
            ])
            ->values()
            ->all();

        return ['data' => $records];
    }

    private function academicContext(Institution $institution, array $filters): array
    {
        $session = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $filters['academic_session_id'])
            ->firstOrFail();
        $class = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $filters['class_id'])
            ->firstOrFail();
        $section = null;
        if (! empty($filters['section_id'])) {
            $section = AcademicSection::query()
                ->where('institution_id', $institution->id)
                ->where('class_id', $class->id)
                ->where('public_id', $filters['section_id'])
                ->first();
            if ($section === null) {
                throw ValidationException::withMessages([
                    'section_id' => ['The selected section must belong to this class.'],
                ]);
            }
        }

        return [$session, $class, $section];
    }

    private function ensureSessionContainsDate(AcademicSession $session, string $date): void
    {
        if ($date < $session->starts_on->toDateString() || $date > $session->ends_on->toDateString()) {
            throw ValidationException::withMessages([
                'attendance_date' => ['The attendance date must fall within the selected academic session.'],
            ]);
        }
    }

    private function enrollmentQuery(
        Institution $institution,
        AcademicSession $session,
        AcademicClass $class,
        ?AcademicSection $section,
        string $date,
    ): Builder {
        return StudentEnrollment::query()
            ->where('institution_id', $institution->id)
            ->where('academic_session_id', $session->id)
            ->where('class_id', $class->id)
            ->when($section !== null, fn (Builder $query) => $query->where('section_id', $section->id))
            ->whereIn('status', ['active', 'transferred', 'withdrawn'])
            ->whereDate('started_on', '<=', $date)
            ->where(fn (Builder $query) => $query->whereNull('ended_on')->orWhereDate('ended_on', '>=', $date));
    }

    private function employeesAtDate(Institution $institution, string $date): Builder
    {
        return Employee::query()
            ->where('institution_id', $institution->id)
            ->whereDate('joined_on', '<=', $date)
            ->whereDoesntHave('statusHistory', fn (Builder $query) => $query
                ->whereDate('effective_on', '<=', $date)
                ->whereIn('to_status', ['resigned', 'terminated']));
    }
}
