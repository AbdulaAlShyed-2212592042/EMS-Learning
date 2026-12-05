<?php

namespace App\Services;

use App\Models\AcademicClass;
use App\Models\AcademicClassSubject;
use App\Models\AcademicClassTeacherAssignment;
use App\Models\AcademicSection;
use App\Models\AcademicSession;
use App\Models\AcademicSubject;
use App\Models\Employee;
use App\Models\EmployeeEmploymentHistory;
use App\Models\EmployeeLeaveApplication;
use App\Models\EmployeeQualification;
use App\Models\EmployeeStatusHistory;
use App\Models\EmployeeTeachingAssignment;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class EmployeeManagementService
{
    public function register(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): Employee {
        try {
            return DB::transaction(function () use ($institution, $actor, $data, $request): Employee {
                $assignments = $data['teaching_assignments'] ?? [];
                if ($data['employee_type'] !== 'teacher' && $assignments !== []) {
                    throw ValidationException::withMessages([
                        'teaching_assignments' => ['Only teachers can have teaching assignments.'],
                    ]);
                }

                $employee = Employee::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'user_id' => $this->resolveLinkedUser(
                        $institution,
                        $data['linked_user_public_id'] ?? null,
                    ),
                    'employee_number' => Str::upper(trim($data['employee_number'] ?? '')) ?: 'EMP-'.Str::ulid(),
                    'employee_type' => $data['employee_type'],
                    'full_name' => trim($data['full_name']),
                    'full_name_bn' => $data['full_name_bn'] ?? null,
                    'gender' => $data['gender'] ?? null,
                    'date_of_birth' => $data['date_of_birth'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'email' => isset($data['email']) ? Str::lower(trim($data['email'])) : null,
                    'address' => $data['address'] ?? null,
                    'department' => $data['department'] ?? null,
                    'designation' => trim($data['designation']),
                    'employment_type' => $data['employment_type'],
                    'joined_on' => $data['joined_on'],
                    'status' => 'active',
                ]);

                EmployeeEmploymentHistory::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'employee_id' => $employee->id,
                    'department' => $employee->department,
                    'designation' => $employee->designation,
                    'employment_type' => $employee->employment_type,
                    'starts_on' => $employee->joined_on,
                    'changed_by' => $actor->id,
                ]);
                $this->recordStatus($institution, $employee, null, 'active', $employee->joined_on, 'Employee registered', $actor);
                $this->replaceQualifications($employee, $institution, $data['qualifications'] ?? []);
                $this->appendTeachingAssignments($employee, $institution, $assignments, $actor);
                app(AuditLogger::class)->record(
                    'employee.registered',
                    $actor,
                    $institution,
                    $employee,
                    [
                        'employee_number' => $employee->employee_number,
                        'employee_type' => $employee->employee_type,
                        'qualification_count' => count($data['qualifications'] ?? []),
                        'teaching_assignment_count' => count($assignments),
                    ],
                    $request,
                );

                return $this->loadProfile($employee);
            });
        } catch (QueryException $exception) {
            $this->translateUniqueConflict($exception);
        }
    }

    public function updateProfile(
        Employee $employee,
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): Employee {
        try {
            return DB::transaction(function () use ($employee, $institution, $actor, $data, $request): Employee {
                $employee = $this->lockEmployee($institution, $employee->public_id);
                $changes = array_intersect_key($data, array_flip([
                    'full_name',
                    'full_name_bn',
                    'gender',
                    'date_of_birth',
                    'phone',
                    'email',
                    'address',
                ]));
                if (array_key_exists('email', $changes) && $changes['email'] !== null) {
                    $changes['email'] = Str::lower(trim($changes['email']));
                }
                if (array_key_exists('linked_user_public_id', $data)) {
                    $changes['user_id'] = $this->resolveLinkedUser(
                        $institution,
                        $data['linked_user_public_id'],
                    );
                }
                $employee->fill($changes);
                $changedFields = array_keys($employee->getDirty());
                if ($employee->isDirty()) {
                    $employee->save();
                }

                if (array_key_exists('qualifications', $data)) {
                    $this->replaceQualifications($employee, $institution, $data['qualifications']);
                    $changedFields[] = 'qualifications';
                }

                if ($changedFields !== []) {
                    app(AuditLogger::class)->record(
                        'employee.profile_updated',
                        $actor,
                        $institution,
                        $employee,
                        ['fields' => array_values(array_unique($changedFields))],
                        $request,
                    );
                }

                return $this->loadProfile($employee->refresh());
            });
        } catch (QueryException $exception) {
            $this->translateUniqueConflict($exception);
        }
    }

    public function replaceTeachingAssignments(
        Institution $institution,
        string $employeePublicId,
        User $actor,
        array $assignments,
        Request $request,
    ): Employee {
        try {
            return DB::transaction(function () use (
                $institution,
                $employeePublicId,
                $actor,
                $assignments,
                $request,
            ): Employee {
                $employee = $this->lockEmployee($institution, $employeePublicId);
                if ($employee->employee_type !== 'teacher') {
                    throw ValidationException::withMessages([
                        'teaching_assignments' => ['Only teachers can have teaching assignments.'],
                    ]);
                }
                if ($employee->status !== 'active') {
                    throw new ConflictHttpException('Teaching assignments can only be changed for active employees.');
                }

                EmployeeTeachingAssignment::query()
                    ->where('institution_id', $institution->id)
                    ->where('employee_id', $employee->id)
                    ->whereNull('ends_on')
                    ->update(['ends_on' => now()->toDateString(), 'updated_at' => now()]);
                $this->appendTeachingAssignments($employee, $institution, $assignments, $actor);
                app(AuditLogger::class)->record(
                    'employee.teaching_assignments_updated',
                    $actor,
                    $institution,
                    $employee,
                    ['assignment_count' => count($assignments)],
                    $request,
                );

                return $this->loadProfile($employee);
            });
        } catch (QueryException $exception) {
            $this->translateUniqueConflict($exception);
        }
    }

    public function transfer(
        Institution $institution,
        string $employeePublicId,
        User $actor,
        array $data,
        Request $request,
    ): Employee {
        return DB::transaction(function () use (
            $institution,
            $employeePublicId,
            $actor,
            $data,
            $request,
        ): Employee {
            $employee = $this->lockEmployee($institution, $employeePublicId);
            if ($employee->status !== 'active') {
                throw new ConflictHttpException('Only active employees can be transferred.');
            }

            $currentHistory = EmployeeEmploymentHistory::query()
                ->where('institution_id', $institution->id)
                ->where('employee_id', $employee->id)
                ->whereNull('ends_on')
                ->lockForUpdate()
                ->firstOrFail();
            $effectiveOn = $data['effective_on'];
            if ($effectiveOn <= $currentHistory->starts_on->toDateString()) {
                throw ValidationException::withMessages([
                    'effective_on' => ['The transfer date must be after the current assignment start date.'],
                ]);
            }

            $department = $data['department'] ?? $employee->department;
            $designation = $data['designation'] ?? $employee->designation;
            $employmentType = $data['employment_type'] ?? $employee->employment_type;
            if (
                $department === $employee->department
                && $designation === $employee->designation
                && $employmentType === $employee->employment_type
            ) {
                throw ValidationException::withMessages([
                    'department' => ['Choose a new department, designation, or employment type.'],
                ]);
            }

            $currentHistory->forceFill([
                'ends_on' => Carbon::parse($effectiveOn)->subDay()->toDateString(),
            ])->save();
            $employee->forceFill([
                'department' => $department,
                'designation' => $designation,
                'employment_type' => $employmentType,
            ])->save();
            EmployeeEmploymentHistory::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'employee_id' => $employee->id,
                'department' => $department,
                'designation' => $designation,
                'employment_type' => $employmentType,
                'starts_on' => $effectiveOn,
                'changed_by' => $actor->id,
                'reason' => $data['reason'],
            ]);
            app(AuditLogger::class)->record(
                'employee.transferred',
                $actor,
                $institution,
                $employee,
                [
                    'from_department' => $currentHistory->department,
                    'from_designation' => $currentHistory->designation,
                    'to_department' => $department,
                    'to_designation' => $designation,
                    'effective_on' => $effectiveOn,
                    'reason' => $data['reason'],
                ],
                $request,
            );

            return $this->loadProfile($employee);
        });
    }

    public function endEmployment(
        Institution $institution,
        string $employeePublicId,
        User $actor,
        array $data,
        string $status,
        Request $request,
    ): Employee {
        return DB::transaction(function () use (
            $institution,
            $employeePublicId,
            $actor,
            $data,
            $status,
            $request,
        ): Employee {
            $employee = $this->lockEmployee($institution, $employeePublicId);
            if ($employee->status !== 'active') {
                throw new ConflictHttpException('Only active employees can have employment ended.');
            }

            $effectiveOn = $data['effective_on'] ?? now()->toDateString();
            $history = EmployeeEmploymentHistory::query()
                ->where('institution_id', $institution->id)
                ->where('employee_id', $employee->id)
                ->whereNull('ends_on')
                ->lockForUpdate()
                ->firstOrFail();
            if ($effectiveOn < $history->starts_on->toDateString()) {
                throw ValidationException::withMessages([
                    'effective_on' => ['The end date cannot be before the current assignment start date.'],
                ]);
            }

            $history->forceFill(['ends_on' => $effectiveOn])->save();
            EmployeeTeachingAssignment::query()
                ->where('institution_id', $institution->id)
                ->where('employee_id', $employee->id)
                ->whereNull('ends_on')
                ->update(['ends_on' => $effectiveOn, 'updated_at' => now()]);
            $futureClassTeacherAssignment = AcademicClassTeacherAssignment::query()
                ->where('institution_id', $institution->id)
                ->where('employee_id', $employee->id)
                ->whereNull('ends_on')
                ->whereDate('starts_on', '>', $effectiveOn)
                ->exists();
            if ($futureClassTeacherAssignment) {
                throw ValidationException::withMessages([
                    'effective_on' => ['Employment cannot end before an active class-teacher assignment starts.'],
                ]);
            }
            AcademicClassTeacherAssignment::query()
                ->where('institution_id', $institution->id)
                ->where('employee_id', $employee->id)
                ->whereNull('ends_on')
                ->update(['ends_on' => $effectiveOn, 'updated_at' => now()]);
            $previousStatus = $employee->status;
            $employee->forceFill(['status' => $status])->save();
            $this->recordStatus($institution, $employee, $previousStatus, $status, $effectiveOn, $data['reason'], $actor);
            app(AuditLogger::class)->record(
                'employee.'.$status,
                $actor,
                $institution,
                $employee,
                ['effective_on' => $effectiveOn, 'reason' => $data['reason']],
                $request,
            );

            return $this->loadProfile($employee);
        });
    }

    public function applyLeave(
        Institution $institution,
        string $employeePublicId,
        User $actor,
        array $data,
        bool $canManage,
        Request $request,
    ): EmployeeLeaveApplication {
        return DB::transaction(function () use (
            $institution,
            $employeePublicId,
            $actor,
            $data,
            $canManage,
            $request,
        ): EmployeeLeaveApplication {
            $employee = $this->lockEmployee($institution, $employeePublicId);
            if (! $canManage && $employee->user_id !== $actor->id) {
                abort(403, 'You may only apply for leave on your own linked employee profile.');
            }
            if ($employee->status !== 'active') {
                throw new ConflictHttpException('Leave applications are only available for active employees.');
            }

            $overlapExists = EmployeeLeaveApplication::query()
                ->where('institution_id', $institution->id)
                ->where('employee_id', $employee->id)
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('starts_on', '<=', $data['ends_on'])
                ->whereDate('ends_on', '>=', $data['starts_on'])
                ->exists();
            if ($overlapExists) {
                throw ValidationException::withMessages([
                    'starts_on' => ['This leave period overlaps a pending or approved leave application.'],
                ]);
            }

            $leave = EmployeeLeaveApplication::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'employee_id' => $employee->id,
                'leave_type' => $data['leave_type'],
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'reason' => trim($data['reason']),
                'status' => 'pending',
                'submitted_by' => $actor->id,
            ]);
            app(AuditLogger::class)->record(
                'employee.leave_submitted',
                $actor,
                $institution,
                $leave,
                [
                    'employee_id' => $employee->public_id,
                    'leave_type' => $leave->leave_type,
                    'starts_on' => $leave->starts_on->toDateString(),
                    'ends_on' => $leave->ends_on->toDateString(),
                ],
                $request,
            );

            return $leave->load(['employee', 'submitter']);
        });
    }

    public function decideLeave(
        Institution $institution,
        string $leavePublicId,
        User $actor,
        string $status,
        ?string $reason,
        Request $request,
    ): EmployeeLeaveApplication {
        return DB::transaction(function () use (
            $institution,
            $leavePublicId,
            $actor,
            $status,
            $reason,
            $request,
        ): EmployeeLeaveApplication {
            $leave = EmployeeLeaveApplication::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $leavePublicId)
                ->lockForUpdate()
                ->firstOrFail();
            $leave->load('employee');
            if ($leave->status !== 'pending') {
                throw new ConflictHttpException('Only pending leave applications can be decided.');
            }
            if ($leave->employee->user_id === $actor->id) {
                abort(403, 'Employees cannot approve or reject their own leave application.');
            }

            $leave->forceFill([
                'status' => $status,
                'decided_by' => $actor->id,
                'decision_reason' => $reason,
                'decided_at' => now(),
            ])->save();
            app(AuditLogger::class)->record(
                'employee.leave_'.$status,
                $actor,
                $institution,
                $leave,
                ['employee_id' => $leave->employee->public_id, 'reason' => $reason],
                $request,
            );

            return $leave->load(['employee', 'submitter', 'decider']);
        });
    }

    public function findEmployee(Institution $institution, string $publicId): Employee
    {
        return Employee::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $publicId)
            ->firstOrFail();
    }

    public function loadProfile(Employee $employee): Employee
    {
        return $employee->load([
            'linkedUser:id,public_id,name,email',
            'employmentHistory.changedBy:id,name',
            'statusHistory.changedBy:id,name',
            'qualifications',
            'teachingAssignments.academicSession',
            'teachingAssignments.academicClass',
            'teachingAssignments.section',
            'teachingAssignments.subject',
            'documents',
            'leaveApplications.submitter:id,name',
            'leaveApplications.decider:id,name',
        ]);
    }

    private function lockEmployee(Institution $institution, string $publicId): Employee
    {
        return Employee::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $publicId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function resolveLinkedUser(Institution $institution, ?string $userPublicId): ?int
    {
        if ($userPublicId === null || $userPublicId === '') {
            return null;
        }

        $user = User::query()
            ->where('public_id', $userPublicId)
            ->whereHas('memberships', fn ($query) => $query
                ->where('institution_id', $institution->id)
                ->where('status', 'active'))
            ->first();
        if ($user === null) {
            throw ValidationException::withMessages([
                'linked_user_public_id' => ['Choose an active member of this institution.'],
            ]);
        }

        return $user->id;
    }

    private function replaceQualifications(Employee $employee, Institution $institution, array $qualifications): void
    {
        EmployeeQualification::query()
            ->where('institution_id', $institution->id)
            ->where('employee_id', $employee->id)
            ->delete();

        foreach ($qualifications as $qualification) {
            EmployeeQualification::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'employee_id' => $employee->id,
                ...$qualification,
            ]);
        }
    }

    private function appendTeachingAssignments(
        Employee $employee,
        Institution $institution,
        array $assignments,
        User $actor,
    ): void {
        foreach ($assignments as $assignment) {
            $session = AcademicSession::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $assignment['academic_session_id'])
                ->first();
            $class = AcademicClass::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $assignment['class_id'])
                ->first();
            if ($session === null || $class === null
                || in_array($session->status, ['closed', 'inactive'], true)
                || in_array($session->academicYear->status, ['closed', 'inactive'], true)
                || $class->status !== 'active') {
                throw ValidationException::withMessages([
                    'teaching_assignments' => ['Select an open academic session and active class belonging to this institution.'],
                ]);
            }

            $sectionId = null;
            $section = null;
            if (! empty($assignment['section_id'])) {
                $section = AcademicSection::query()
                    ->where('institution_id', $institution->id)
                    ->where('class_id', $class->id)
                    ->where('public_id', $assignment['section_id'])
                    ->where('status', 'active')
                    ->first();
                if ($section === null) {
                    throw ValidationException::withMessages([
                        'teaching_assignments' => ['Each section must belong to its selected class.'],
                    ]);
                }
                $sectionId = $section->id;
            }

            $subjectId = null;
            $subjectName = trim($assignment['subject_name'] ?? '');
            if (! empty($assignment['subject_public_id'])) {
                $subject = AcademicSubject::query()
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $assignment['subject_public_id'])
                    ->where('status', 'active')
                    ->firstOrFail();
                $offering = AcademicClassSubject::query()
                    ->where('institution_id', $institution->id)
                    ->where('academic_session_id', $session->id)
                    ->where('class_id', $class->id)
                    ->where('subject_id', $subject->id)
                    ->whereNull('ends_on')
                    ->where(function ($query) use ($sectionId): void {
                        $query->whereNull('section_id');
                        if ($sectionId !== null) {
                            $query->orWhere('section_id', $sectionId);
                        }
                    })
                    ->exists();
                if (! $offering) {
                    throw ValidationException::withMessages([
                        'teaching_assignments' => ['Each selected subject must be offered to the selected class and section.'],
                    ]);
                }
                $subjectId = $subject->id;
                $subjectName = $subject->name;
            }

            EmployeeTeachingAssignment::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'employee_id' => $employee->id,
                'academic_session_id' => $session->id,
                'class_id' => $class->id,
                'section_id' => $sectionId,
                'subject_name' => $subjectName,
                'subject_id' => $subjectId,
                'starts_on' => $assignment['starts_on'] ?? now()->toDateString(),
                'assigned_by' => $actor->id,
            ]);
        }
    }

    private function recordStatus(
        Institution $institution,
        Employee $employee,
        ?string $from,
        string $to,
        string $effectiveOn,
        string $reason,
        User $actor,
    ): void {
        EmployeeStatusHistory::query()->create([
            'institution_id' => $institution->id,
            'employee_id' => $employee->id,
            'from_status' => $from,
            'to_status' => $to,
            'effective_on' => $effectiveOn,
            'reason' => $reason,
            'changed_by' => $actor->id,
        ]);
    }

    private function translateUniqueConflict(QueryException $exception): never
    {
        if (($exception->errorInfo[0] ?? null) !== '23505') {
            throw $exception;
        }

        $constraint = $exception->errorInfo[2] ?? '';
        $field = str_contains($constraint, 'employee_number')
            ? 'employee_number'
            : (str_contains($constraint, 'user_id') ? 'linked_user_public_id' : 'teaching_assignments');

        throw ValidationException::withMessages([
            $field => ['The employee identifier, linked account, or teaching assignment is already in use.'],
        ]);
    }
}
