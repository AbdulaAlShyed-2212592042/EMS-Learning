<?php

namespace App\Services;

use App\Models\AcademicClass;
use App\Models\AcademicGroup;
use App\Models\AcademicSection;
use App\Models\AcademicSession;
use App\Models\AcademicShift;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentAcademicDecision;
use App\Models\StudentEnrollment;
use App\Models\StudentStatusHistory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class StudentProgressionService
{
    public function decide(
        Institution $institution,
        User $actor,
        string $studentPublicId,
        array $data,
        Request $request,
    ): array {
        return $this->decideMany($institution, $actor, [[
            ...$data,
            'student_id' => $studentPublicId,
        ]], $request)[0];
    }

    public function decideMany(
        Institution $institution,
        User $actor,
        array $items,
        Request $request,
    ): array {
        try {
            return DB::transaction(function () use ($institution, $actor, $items, $request): array {
                $results = [];
                foreach ($items as $item) {
                    $results[] = $this->decideOne($institution, $actor, $item, $request);
                }

                return $results;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw new ConflictHttpException(
                    'A target enrollment or roll number already exists; no students were changed.',
                    $exception,
                );
            }

            throw $exception;
        }
    }

    public function readmit(
        Institution $institution,
        User $actor,
        string $studentPublicId,
        array $data,
        Request $request,
    ): Student {
        try {
            return DB::transaction(function () use (
                $institution,
                $actor,
                $studentPublicId,
                $data,
                $request,
            ): Student {
                $student = Student::query()
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $studentPublicId)
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($student->status !== 'withdrawn') {
                    throw new ConflictHttpException('Only withdrawn students can be readmitted.');
                }

                $activeEnrollment = StudentEnrollment::query()
                    ->where('institution_id', $institution->id)
                    ->where('student_id', $student->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();
                if ($activeEnrollment !== null) {
                    throw new ConflictHttpException('The student already has an active enrollment.');
                }

                $assignment = $this->resolveAssignment($institution, $data);
                $session = AcademicSession::query()->findOrFail($assignment['academic_session_id']);
                $effectiveDate = $data['effective_date'] ?? max(
                    now()->toDateString(),
                    $session->starts_on->toDateString(),
                    $student->withdrawn_at?->toDateString() ?? now()->toDateString(),
                );
                if ($student->withdrawn_at !== null
                    && $effectiveDate < $student->withdrawn_at->toDateString()) {
                    throw ValidationException::withMessages([
                        'effective_date' => ['The readmission date cannot precede the withdrawal date.'],
                    ]);
                }
                if ($effectiveDate < $session->starts_on->toDateString()
                    || $effectiveDate > $session->ends_on->toDateString()) {
                    throw ValidationException::withMessages([
                        'effective_date' => ['The readmission date must fall within the selected session.'],
                    ]);
                }
                $this->ensureRollNumberAvailable($institution, $assignment, $data['roll_number']);

                $enrollment = StudentEnrollment::query()->create([
                    ...$assignment,
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'student_id' => $student->id,
                    'roll_number' => trim($data['roll_number']),
                    'status' => 'active',
                    'started_on' => $effectiveDate,
                    'change_reason' => $data['reason'],
                ]);
                $student->forceFill([
                    'status' => 'admitted',
                    'admitted_at' => now(),
                    'withdrawn_at' => null,
                ])->save();
                StudentStatusHistory::query()->create([
                    'institution_id' => $institution->id,
                    'student_id' => $student->id,
                    'from_status' => 'withdrawn',
                    'to_status' => 'admitted',
                    'reason' => $data['reason'],
                    'changed_by' => $actor->id,
                ]);
                app(AuditLogger::class)->record(
                    'student.readmitted',
                    $actor,
                    $institution,
                    $student,
                    [
                        'enrollment_id' => $enrollment->public_id,
                        'effective_date' => $effectiveDate,
                        'reason' => $data['reason'],
                    ],
                    $request,
                );

                return $student->load([
                    'enrollments.academicSession.academicYear',
                    'enrollments.academicClass',
                    'enrollments.section',
                    'enrollments.academicGroup',
                    'enrollments.shift',
                    'statusHistory',
                ]);
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw new ConflictHttpException('The readmission roll number is already in use.', $exception);
            }

            throw $exception;
        }
    }

    private function decideOne(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): array {
        $this->validateOutcome($data);
        $student = Student::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $data['student_id'])
            ->lockForUpdate()
            ->firstOrFail();
        if ($student->status !== 'admitted') {
            throw new ConflictHttpException('Only admitted students can be promoted or repeated.');
        }

        $source = StudentEnrollment::query()
            ->where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();
        if ($source === null) {
            throw new ConflictHttpException('The student has no active enrollment.');
        }

        $activeEnrollments = StudentEnrollment::query()
            ->where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->count();
        if ($activeEnrollments !== 1) {
            throw new ConflictHttpException('The student has inconsistent active enrollment history.');
        }

        $assignment = $this->resolveAssignment($institution, $data);
        if ($assignment['academic_session_id'] === $source->academic_session_id) {
            throw ValidationException::withMessages([
                'academic_session_id' => ['Select a different target academic session.'],
            ]);
        }
        if ($data['academic_result'] === 'failed' && $data['decision'] !== 'repeated') {
            throw ValidationException::withMessages([
                'decision' => ['Students with failed subjects must repeat the class.'],
            ]);
        }
        if ($data['decision'] === 'repeated' && $data['academic_result'] === 'passed') {
            throw ValidationException::withMessages([
                'academic_result' => ['A passed student cannot be recorded as repeating.'],
            ]);
        }
        if ($data['decision'] === 'repeated' && $assignment['class_id'] !== $source->class_id) {
            throw ValidationException::withMessages([
                'class_id' => ['A repeated student must remain in the same class.'],
            ]);
        }
        if ($data['decision'] === 'promoted') {
            $sourceClass = AcademicClass::query()->with('academicLevel')->findOrFail($source->class_id);
            $targetClass = AcademicClass::query()->with('academicLevel')->findOrFail($assignment['class_id']);
            if ($sourceClass->academicLevel !== null
                && $targetClass->academicLevel !== null
                && $targetClass->academicLevel->sort_order < $sourceClass->academicLevel->sort_order) {
                throw ValidationException::withMessages([
                    'class_id' => ['A promotion cannot move a student to a lower configured class level.'],
                ]);
            }
        }
        if ($data['academic_result'] === 'passed' && ! empty($data['failed_subjects'])) {
            throw ValidationException::withMessages([
                'failed_subjects' => ['Passed decisions cannot include failed subjects.'],
            ]);
        }

        $targetSession = AcademicSession::query()->findOrFail($assignment['academic_session_id']);
        $effectiveOn = $data['effective_on'] ?? $targetSession->starts_on->toDateString();
        if ($effectiveOn < $source->started_on->toDateString()
            || $effectiveOn < $targetSession->starts_on->toDateString()
            || $effectiveOn > $targetSession->ends_on->toDateString()) {
            throw ValidationException::withMessages([
                'effective_on' => ['The decision date must fall within the target academic session.'],
            ]);
        }

        $duplicate = StudentEnrollment::query()
            ->where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('academic_session_id', $assignment['academic_session_id'])
            ->where('status', 'active')
            ->exists();
        if ($duplicate) {
            throw new ConflictHttpException('The student is already enrolled in the target session.');
        }

        $this->ensureRollNumberAvailable($institution, $assignment, $data['roll_number']);
        $source->forceFill([
            'status' => $data['decision'],
            'ended_on' => $effectiveOn,
            'change_reason' => $data['reason'],
        ])->save();
        $target = StudentEnrollment::query()->create([
            ...$assignment,
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'roll_number' => trim($data['roll_number']),
            'status' => 'active',
            'started_on' => $effectiveOn,
            'change_reason' => $data['reason'],
        ]);
        $decision = StudentAcademicDecision::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'source_enrollment_id' => $source->id,
            'target_enrollment_id' => $target->id,
            'decision' => $data['decision'],
            'academic_result' => $data['academic_result'],
            'reason' => $data['reason'],
            'effective_on' => $effectiveOn,
            'decided_by' => $actor->id,
        ]);
        foreach ($data['failed_subjects'] ?? [] as $subject) {
            $decision->failedSubjects()->create([
                'institution_id' => $institution->id,
                ...$subject,
            ]);
        }

        app(AuditLogger::class)->record(
            'student.academic_decision_recorded',
            $actor,
            $institution,
            $decision,
            [
                'student_id' => $student->public_id,
                'source_enrollment_id' => $source->public_id,
                'target_enrollment_id' => $target->public_id,
                'decision' => $decision->decision,
                'academic_result' => $decision->academic_result,
                'failed_subject_count' => count($data['failed_subjects'] ?? []),
            ],
            $request,
        );

        return [
            'id' => $decision->public_id,
            'student' => [
                'id' => $student->public_id,
                'student_number' => $student->student_number,
                'full_name' => $student->full_name,
            ],
            'decision' => $decision->decision,
            'academic_result' => $decision->academic_result,
            'reason' => $decision->reason,
            'effective_on' => $effectiveOn,
            'source_enrollment_id' => $source->public_id,
            'target_enrollment_id' => $target->public_id,
            'failed_subjects' => $decision->failedSubjects->map(static fn ($failed): array => [
                'subject_name' => $failed->subject_name,
                'assessment_name' => $failed->assessment_name,
                'marks_obtained' => $failed->marks_obtained,
                'marks_total' => $failed->marks_total,
            ])->values(),
        ];
    }

    private function resolveAssignment(Institution $institution, array $data): array
    {
        $session = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $data['academic_session_id'])
            ->with('academicYear')
            ->first();
        if ($session === null
            || in_array($session->status, ['closed', 'inactive'], true)
            || in_array($session->academicYear->status, ['closed', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'academic_session_id' => ['Select an open target academic session in this institution.'],
            ]);
        }

        $class = AcademicClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $data['class_id'])
            ->with('academicLevel')
            ->first();
        if ($class === null || $class->status !== 'active'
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
                    'section_id' => ['Select an active section belonging to the target class.'],
                ]);
            }
        }

        $group = $this->resolveOptional(AcademicGroup::class, $institution, $data['group_id'] ?? null, 'group_id');
        $shift = $this->resolveOptional(AcademicShift::class, $institution, $data['shift_id'] ?? null, 'shift_id');

        return [
            'academic_session_id' => $session->id,
            'class_id' => $class->id,
            'section_id' => $section?->id,
            'group_id' => $group?->id,
            'shift_id' => $shift?->id,
        ];
    }

    private function resolveOptional(
        string $modelClass,
        Institution $institution,
        ?string $publicId,
        string $field,
    ): AcademicGroup|AcademicShift|null {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        $record = $modelClass::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $publicId)
            ->where('status', 'active')
            ->first();
        if ($record === null) {
            throw ValidationException::withMessages([$field => ['Select an active item in this institution.']]);
        }

        return $record;
    }

    private function ensureRollNumberAvailable(Institution $institution, array $assignment, string $rollNumber): void
    {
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

    private function validateOutcome(array $data): void
    {
        $failedSubjects = $data['failed_subjects'] ?? [];
        if ($data['academic_result'] === 'failed' && $failedSubjects === []) {
            throw ValidationException::withMessages([
                'failed_subjects' => ['Record at least one failed subject or examination.'],
            ]);
        }
        if ($data['academic_result'] !== 'failed' && $failedSubjects !== []) {
            throw ValidationException::withMessages([
                'failed_subjects' => ['Failed subjects require a failed academic result.'],
            ]);
        }
        foreach ($failedSubjects as $index => $subject) {
            $hasObtained = isset($subject['marks_obtained']);
            $hasTotal = isset($subject['marks_total']);
            if ($hasObtained !== $hasTotal
                || ($hasObtained && (float) $subject['marks_obtained'] > (float) $subject['marks_total'])) {
                throw ValidationException::withMessages([
                    "failed_subjects.{$index}.marks_obtained" => [
                        'Provide both marks values and ensure obtained marks do not exceed the total.',
                    ],
                ]);
            }
        }
    }
}
