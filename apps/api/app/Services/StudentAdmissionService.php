<?php

namespace App\Services;

use App\Models\AcademicClass;
use App\Models\AcademicGroup;
use App\Models\AcademicSection;
use App\Models\AcademicSession;
use App\Models\AcademicShift;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentStatusHistory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class StudentAdmissionService
{
    public function admit(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): Student {
        try {
            return DB::transaction(function () use ($institution, $actor, $data, $request): Student {
                $assignment = $this->resolveAssignment($institution, $data);
                $this->ensureRollNumberAvailable($institution, $assignment, $data['roll_number']);
                $guardians = $data['guardians'] ?? [];
                if (count(array_filter(
                    $guardians,
                    static fn (array $guardian): bool => (bool) ($guardian['is_primary'] ?? false),
                )) > 1) {
                    throw ValidationException::withMessages([
                        'guardians' => ['Only one guardian can be marked as primary.'],
                    ]);
                }

                $student = Student::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'student_number' => Str::upper(trim($data['student_number'] ?? '')) ?: 'STU-'.Str::ulid(),
                    'full_name' => trim($data['full_name']),
                    'full_name_bn' => $data['full_name_bn'] ?? null,
                    'gender' => $data['gender'],
                    'date_of_birth' => $data['date_of_birth'],
                    'birth_registration_number' => $this->nullableTrim($data['birth_registration_number'] ?? null),
                    'phone' => $data['phone'] ?? null,
                    'email' => isset($data['email']) ? Str::lower(trim($data['email'])) : null,
                    'address' => $data['address'] ?? null,
                    'status' => 'pending',
                ]);

                StudentEnrollment::query()->create([
                    ...$assignment,
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'student_id' => $student->id,
                    'roll_number' => trim($data['roll_number']),
                    'status' => 'pending',
                    'started_on' => now()->toDateString(),
                ]);

                foreach ($guardians as $index => $guardianData) {
                    $guardian = Guardian::query()->create([
                        'public_id' => (string) Str::ulid(),
                        'institution_id' => $institution->id,
                        'full_name' => trim($guardianData['full_name']),
                        'phone' => $guardianData['phone'] ?? null,
                        'email' => isset($guardianData['email'])
                            ? Str::lower(trim($guardianData['email']))
                            : null,
                        'occupation' => $guardianData['occupation'] ?? null,
                        'address' => $guardianData['address'] ?? null,
                    ]);
                    $student->guardians()->attach($guardian->id, [
                        'institution_id' => $institution->id,
                        'relationship' => trim($guardianData['relationship']),
                        'is_primary' => (bool) ($guardianData['is_primary'] ?? ($index === 0)),
                    ]);
                }

                StudentStatusHistory::query()->create([
                    'institution_id' => $institution->id,
                    'student_id' => $student->id,
                    'from_status' => null,
                    'to_status' => 'pending',
                    'changed_by' => $actor->id,
                ]);
                app(AuditLogger::class)->record(
                    'student.admission_submitted',
                    $actor,
                    $institution,
                    $student,
                    ['student_number' => $student->student_number],
                    $request,
                );

                return $this->loadProfile($student);
            });
        } catch (QueryException $exception) {
            $this->translateUniqueConflict($exception);
        }
    }

    public function approve(
        Institution $institution,
        string $studentPublicId,
        User $actor,
        Request $request,
    ): Student {
        return DB::transaction(function () use ($institution, $studentPublicId, $actor, $request): Student {
            $student = $this->lockStudent($institution, $studentPublicId);
            if ($student->status !== 'pending') {
                throw new ConflictHttpException('Only pending admissions can be approved.');
            }

            $enrollment = StudentEnrollment::query()
                ->where('institution_id', $institution->id)
                ->where('student_id', $student->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();
            if ($enrollment === null) {
                throw new ConflictHttpException('The pending academic enrollment no longer exists.');
            }

            $student->forceFill([
                'status' => 'admitted',
                'admitted_at' => now(),
            ])->save();
            $enrollment->forceFill(['status' => 'active'])->save();
            $this->recordStatus($institution, $student, 'pending', 'admitted', null, $actor);
            app(AuditLogger::class)->record(
                'student.admission_approved',
                $actor,
                $institution,
                $student,
                ['enrollment_id' => $enrollment->public_id],
                $request,
            );

            return $this->loadProfile($student);
        });
    }

    public function reject(
        Institution $institution,
        string $studentPublicId,
        User $actor,
        string $reason,
        Request $request,
    ): Student {
        return DB::transaction(function () use (
            $institution,
            $studentPublicId,
            $actor,
            $reason,
            $request,
        ): Student {
            $student = $this->lockStudent($institution, $studentPublicId);
            if ($student->status !== 'pending') {
                throw new ConflictHttpException('Only pending admissions can be rejected.');
            }

            StudentEnrollment::query()
                ->where('institution_id', $institution->id)
                ->where('student_id', $student->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->firstOrFail()
                ->forceFill(['status' => 'rejected', 'ended_on' => now()->toDateString()])
                ->save();
            $student->forceFill(['status' => 'rejected'])->save();
            $this->recordStatus($institution, $student, 'pending', 'rejected', $reason, $actor);
            app(AuditLogger::class)->record(
                'student.admission_rejected',
                $actor,
                $institution,
                $student,
                ['reason' => $reason],
                $request,
            );

            return $this->loadProfile($student);
        });
    }

    public function updateProfile(
        Student $student,
        Institution $institution,
        User $actor,
        array $changes,
        Request $request,
    ): Student {
        return DB::transaction(function () use ($student, $institution, $actor, $changes, $request): Student {
            $student->fill($changes);
            if ($student->isDirty()) {
                $fields = array_keys($student->getDirty());
                $student->save();
                app(AuditLogger::class)->record(
                    'student.profile_updated',
                    $actor,
                    $institution,
                    $student,
                    ['fields' => $fields],
                    $request,
                );
            }

            return $this->loadProfile($student->refresh());
        });
    }

    public function transfer(
        Institution $institution,
        string $studentPublicId,
        User $actor,
        array $data,
        Request $request,
    ): Student {
        try {
            return DB::transaction(function () use (
                $institution,
                $studentPublicId,
                $actor,
                $data,
                $request,
            ): Student {
                $student = $this->lockStudent($institution, $studentPublicId);
                if ($student->status !== 'admitted') {
                    throw new ConflictHttpException('Only admitted students can be transferred.');
                }

                $oldEnrollment = StudentEnrollment::query()
                    ->where('institution_id', $institution->id)
                    ->where('student_id', $student->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();
                if ($oldEnrollment === null) {
                    throw new ConflictHttpException('The student has no active enrollment to transfer.');
                }

                $assignment = $this->resolveAssignment($institution, $data);
                $this->ensureRollNumberAvailable($institution, $assignment, $data['roll_number']);
                $effectiveDate = $data['effective_date'] ?? now()->toDateString();
                if ($effectiveDate < $oldEnrollment->started_on->toDateString()) {
                    throw ValidationException::withMessages([
                        'effective_date' => ['The transfer date cannot precede the active enrollment.'],
                    ]);
                }
                $oldEnrollment->forceFill([
                    'status' => 'transferred',
                    'ended_on' => $effectiveDate,
                    'change_reason' => $data['reason'],
                ])->save();

                StudentEnrollment::query()->create([
                    ...$assignment,
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'student_id' => $student->id,
                    'roll_number' => trim($data['roll_number']),
                    'status' => 'active',
                    'started_on' => $effectiveDate,
                    'change_reason' => $data['reason'],
                ]);
                app(AuditLogger::class)->record(
                    'student.enrollment_transferred',
                    $actor,
                    $institution,
                    $student,
                    [
                        'from_enrollment_id' => $oldEnrollment->public_id,
                        'from_roll_number' => $oldEnrollment->roll_number,
                        'to_roll_number' => trim($data['roll_number']),
                        'effective_date' => $effectiveDate,
                        'reason' => $data['reason'],
                    ],
                    $request,
                );

                return $this->loadProfile($student);
            });
        } catch (QueryException $exception) {
            $this->translateUniqueConflict($exception);
        }
    }

    public function withdraw(
        Institution $institution,
        string $studentPublicId,
        User $actor,
        array $data,
        Request $request,
    ): Student {
        return DB::transaction(function () use (
            $institution,
            $studentPublicId,
            $actor,
            $data,
            $request,
        ): Student {
            $student = $this->lockStudent($institution, $studentPublicId);
            if ($student->status !== 'admitted') {
                throw new ConflictHttpException('Only admitted students can be withdrawn.');
            }

            $effectiveDate = $data['effective_date'] ?? now()->toDateString();
            $enrollment = StudentEnrollment::query()
                ->where('institution_id', $institution->id)
                ->where('student_id', $student->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if ($enrollment === null) {
                throw new ConflictHttpException('The student has no active enrollment to withdraw.');
            }
            if ($effectiveDate < $enrollment->started_on->toDateString()) {
                throw ValidationException::withMessages([
                    'effective_date' => ['The withdrawal date cannot precede the active enrollment.'],
                ]);
            }

            $enrollment->forceFill([
                'status' => 'withdrawn',
                'ended_on' => $effectiveDate,
                'change_reason' => $data['reason'],
            ])->save();
            $student->forceFill([
                'status' => 'withdrawn',
                'withdrawn_at' => now(),
            ])->save();
            $this->recordStatus($institution, $student, 'admitted', 'withdrawn', $data['reason'], $actor);
            app(AuditLogger::class)->record(
                'student.withdrawn',
                $actor,
                $institution,
                $student,
                ['reason' => $data['reason'], 'effective_date' => $effectiveDate],
                $request,
            );

            return $this->loadProfile($student);
        });
    }

    private function resolveAssignment(Institution $institution, array $data): array
    {
        $session = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $data['academic_session_id'])
            ->first();
        $class = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $data['class_id'])
            ->first();

        if ($session === null) {
            throw ValidationException::withMessages(['academic_session_id' => ['Select a session in this institution.']]);
        }
        if ($class === null) {
            throw ValidationException::withMessages(['class_id' => ['Select a class in this institution.']]);
        }
        if (in_array($session->status, ['closed', 'inactive'], true)
            || in_array($session->academicYear->status, ['closed', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'academic_session_id' => ['Select an open academic session for enrollment.'],
            ]);
        }
        if ($class->status !== 'active'
            || ($class->academicLevel !== null && $class->academicLevel->status !== 'active')) {
            throw ValidationException::withMessages([
                'class_id' => ['Select an active class and class level.'],
            ]);
        }

        $section = null;
        if (! empty($data['section_id'])) {
            $section = AcademicSection::query()
                ->where('institution_id', $institution->id)
                ->where('class_id', $class->id)
                ->where('public_id', $data['section_id'])
                ->where('status', 'active')
                ->first();
            if ($section === null) {
                throw ValidationException::withMessages([
                    'section_id' => ['Select a section belonging to the selected class.'],
                ]);
            }
        }

        $group = $this->resolveOptionalAcademicItem(AcademicGroup::class, $institution, $data['group_id'] ?? null, 'group_id');
        $shift = $this->resolveOptionalAcademicItem(AcademicShift::class, $institution, $data['shift_id'] ?? null, 'shift_id');

        return [
            'academic_session_id' => $session->id,
            'class_id' => $class->id,
            'section_id' => $section?->id,
            'group_id' => $group?->id,
            'shift_id' => $shift?->id,
        ];
    }

    private function resolveOptionalAcademicItem(
        string $modelClass,
        Institution $institution,
        ?string $publicId,
        string $field,
    ): AcademicGroup|AcademicShift|null {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        $item = $modelClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $publicId)
            ->where('status', 'active')
            ->first();
        if ($item === null) {
            throw ValidationException::withMessages([$field => ['Select an item in this institution.']]);
        }

        return $item;
    }

    private function ensureRollNumberAvailable(
        Institution $institution,
        array $assignment,
        string $rollNumber,
    ): void {
        $query = StudentEnrollment::query()
            ->where('institution_id', $institution->id)
            ->where('academic_session_id', $assignment['academic_session_id'])
            ->where('class_id', $assignment['class_id'])
            ->where('roll_number', trim($rollNumber));

        foreach (['section_id', 'group_id', 'shift_id'] as $field) {
            $assignment[$field] === null
                ? $query->whereNull($field)
                : $query->where($field, $assignment[$field]);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'roll_number' => ['This roll number is already assigned in the selected academic context.'],
            ]);
        }
    }

    private function lockStudent(Institution $institution, string $publicId): Student
    {
        return Student::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $publicId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function loadProfile(Student $student): Student
    {
        return $student->load([
            'guardians',
            'enrollments.academicSession.academicYear',
            'enrollments.academicClass',
            'enrollments.section',
            'enrollments.academicGroup',
            'enrollments.shift',
            'documents',
            'statusHistory',
        ]);
    }

    private function recordStatus(
        Institution $institution,
        Student $student,
        ?string $from,
        string $to,
        ?string $reason,
        User $actor,
    ): void {
        StudentStatusHistory::query()->create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'changed_by' => $actor->id,
        ]);
    }

    private function nullableTrim(?string $value): ?string
    {
        $trimmed = trim($value ?? '');

        return $trimmed === '' ? null : $trimmed;
    }

    private function translateUniqueConflict(QueryException $exception): never
    {
        if (($exception->errorInfo[0] ?? null) !== '23505') {
            throw $exception;
        }

        $constraint = $exception->errorInfo[2] ?? '';
        $field = str_contains($constraint, 'roll_context')
            ? 'roll_number'
            : (str_contains($constraint, 'birth_registration') ? 'birth_registration_number' : 'student_number');

        throw ValidationException::withMessages([
            $field => ['The student identifier or roll number is already in use for this institution.'],
        ]);
    }
}
