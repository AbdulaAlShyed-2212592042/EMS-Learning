<?php

namespace App\Services;

use App\Models\AcademicClass;
use App\Models\AcademicClassSubject;
use App\Models\AcademicSection;
use App\Models\AcademicSession;
use App\Models\AcademicSubject;
use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\EmployeeTeachingAssignment;
use App\Models\Examination;
use App\Models\ExaminationSchedule;
use App\Models\ExaminationSubject;
use App\Models\GradingRange;
use App\Models\GradingSystem;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentExaminationMark;
use App\Models\StudentExaminationResult;
use App\Models\StudentExaminationResultRevision;
use App\Models\StudentExaminationResultSubject;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ExaminationService
{
    public function __construct(private AuditLogger $auditLogger)
    {
    }

    public function exams(Institution $institution, array $filters): array
    {
        $query = Examination::query()->where('institution_id', $institution->id)
            ->with(['academicYear', 'academicSession']);
        if (! empty($filters['search'])) {
            $query->where('name', 'ilike', '%'.trim($filters['search']).'%');
        }
        if (! empty($filters['academic_year'])) {
            $query->whereHas('academicYear', fn ($q) => $q->where('public_id', $filters['academic_year']));
        }
        if (! empty($filters['exam_type'])) {
            $query->where('exam_type', $filters['exam_type']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        $page = $query->orderByDesc('starts_on')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

        return [
            'data' => $page->getCollection()->map(fn (Examination $exam): array => $this->examSummary($exam))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ];
    }

    public function createExamination(Institution $institution, User $actor, array $data, Request $request): Examination
    {
        $year = AcademicYear::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $data['academic_year_public_id'])
            ->first();
        if ($year === null) throw $this->validation('academic_year_public_id', 'Select a valid academic year.');

        $session = null;
        if (! empty($data['academic_session_public_id'])) {
            $session = AcademicSession::query()
                ->where('institution_id', $institution->id)
                ->where('academic_year_id', $year->id)
                ->where('public_id', $data['academic_session_public_id'])
                ->first();
            if ($session === null) throw $this->validation('academic_session_public_id', 'Select a session from the same academic year.');
        }
        if ($data['ends_on'] < $data['starts_on']) throw $this->validation('ends_on', 'End date must be on or after the start date.');
        if ($session !== null && ($data['starts_on'] < $session->starts_on->toDateString() || $data['ends_on'] > $session->ends_on->toDateString())) {
            throw $this->validation('starts_on', 'Examination dates must fall within the academic session.');
        }

        $exam = DB::transaction(function () use ($institution, $actor, $year, $session, $data, $request): Examination {
            $exam = Examination::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'academic_year_id' => $year->id,
                'academic_session_id' => $session?->id,
                'name' => trim($data['name']),
                'exam_type' => $data['exam_type'],
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'status' => $data['status'] ?? 'draft',
                'instructions' => $data['instructions'] ?? null,
                'created_by' => $actor->id,
            ]);
            $this->auditLogger->record('examination.created', $actor, $institution, $exam, ['name' => $exam->name], $request);
            return $exam;
        });
        return $exam->load(['academicYear', 'academicSession', 'subjects.subject', 'subjects.academicClass', 'subjects.section']);
    }

    public function updateExamination(Institution $institution, User $actor, string $publicId, array $data, Request $request): Examination
    {
        $exam = $this->findExam($institution, $publicId);
        if ($exam->status === 'completed' && ! empty($data)) {
            throw ValidationException::withMessages(['examination' => 'Completed examinations cannot be edited.']);
        }
        if (array_key_exists('starts_on', $data) && array_key_exists('ends_on', $data)
            && $data['ends_on'] < $data['starts_on']) {
            throw $this->validation('ends_on', 'End date must be on or after the start date.');
        }
        if (isset($data['starts_on']) && $exam->academicSession !== null
            && $data['starts_on'] < $exam->academicSession->starts_on->toDateString()) {
            throw $this->validation('starts_on', 'Examination dates must fall within the academic session.');
        }
        if (isset($data['ends_on']) && $exam->academicSession !== null
            && $data['ends_on'] > $exam->academicSession->ends_on->toDateString()) {
            throw $this->validation('ends_on', 'Examination dates must fall within the academic session.');
        }
        DB::transaction(function () use ($exam, $actor, $institution, $data, $request): void {
            $before = $exam->only(['name', 'exam_type', 'starts_on', 'ends_on', 'status', 'instructions']);
            $exam->fill([
                'name' => $data['name'] ?? $exam->name,
                'exam_type' => $data['exam_type'] ?? $exam->exam_type,
                'starts_on' => $data['starts_on'] ?? $exam->starts_on->toDateString(),
                'ends_on' => $data['ends_on'] ?? $exam->ends_on->toDateString(),
                'status' => $data['status'] ?? $exam->status,
                'instructions' => array_key_exists('instructions', $data) ? $data['instructions'] : $exam->instructions,
            ]);
            $exam->save();
            $this->auditLogger->record('examination.updated', $actor, $institution, $exam, ['before' => $before, 'after' => $exam->only(['name', 'exam_type', 'starts_on', 'ends_on', 'status', 'instructions'])], $request);
        });
        return $exam->load(['academicYear', 'academicSession', 'subjects.subject', 'subjects.academicClass', 'subjects.section']);
    }

    public function findExam(Institution $institution, string $publicId): Examination
    {
        $exam = Examination::query()->where('institution_id', $institution->id)
            ->where('public_id', $publicId)
            ->with(['academicYear', 'academicSession'])
            ->first();
        if ($exam === null) throw new NotFoundHttpException('Examination not found.');
        return $exam;
    }

    public function configureSubject(Institution $institution, User $actor, string $examId, array $data, Request $request): ExaminationSubject
    {
        $exam = $this->findExam($institution, $examId);
        $class = AcademicClass::query()->where('institution_id', $institution->id)->where('public_id', $data['academic_class_public_id'])->first();
        $subject = AcademicSubject::query()->where('institution_id', $institution->id)->where('public_id', $data['subject_public_id'])->first();
        if ($class === null) throw $this->validation('academic_class_public_id', 'Select a valid class.');
        if ($subject === null) throw $this->validation('subject_public_id', 'Select a valid subject.');

        $offered = AcademicClassSubject::query()
            ->where('institution_id', $institution->id)
            ->where('class_id', $class->id)
            ->where('subject_id', $subject->id)
            ->when($exam->academic_session_id, fn ($q) => $q->where('academic_session_id', $exam->academic_session_id))
            ->exists();
        if (! $offered) throw $this->validation('subject_public_id', 'The subject is not offered for this class and examination session.');

        $section = null;
        if (! empty($data['academic_section_public_id'])) {
            $section = AcademicSection::query()
                ->where('institution_id', $institution->id)->where('class_id', $class->id)
                ->where('public_id', $data['academic_section_public_id'])->first();
            if ($section === null) throw $this->validation('academic_section_public_id', 'Select a section belonging to the class.');
        }
        $this->validateMarks($data);

        return DB::transaction(function () use ($institution, $actor, $exam, $class, $section, $subject, $data, $request): ExaminationSubject {
            $exists = ExaminationSubject::query()
                ->where('institution_id', $institution->id)
                ->where('examination_id', $exam->id)
                ->where('academic_class_id', $class->id)
                ->where('academic_section_id', $section?->id)
                ->where('subject_id', $subject->id)
                ->exists();
            if ($exists) throw ValidationException::withMessages(['subject_public_id' => 'This subject is already configured for the examination class and section.']);

            $configured = ExaminationSubject::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'examination_id' => $exam->id,
                'academic_class_id' => $class->id,
                'academic_section_id' => $section?->id,
                'subject_id' => $subject->id,
                'full_marks' => $data['full_marks'],
                'pass_marks' => $data['pass_marks'],
                'theory_marks' => $data['theory_marks'] ?? null,
                'practical_marks' => $data['practical_marks'] ?? null,
                'internal_marks' => $data['internal_marks'] ?? null,
                'is_compulsory' => $data['is_compulsory'] ?? true,
            ]);
            $this->auditLogger->record('examination.subject_configured', $actor, $institution, $configured, ['examination_id' => $exam->public_id, 'subject_id' => $subject->public_id], $request);
            return $configured->load(['subject', 'academicClass', 'section']);
        });
    }

    public function schedule(Institution $institution, User $actor, string $examId, array $data, Request $request): ExaminationSchedule
    {
        $exam = $this->findExam($institution, $examId);
        $configured = ExaminationSubject::query()
            ->where('institution_id', $institution->id)
            ->where('examination_id', $exam->id)
            ->where('public_id', $data['examination_subject_public_id'])
            ->first();
        if ($configured === null) throw $this->validation('examination_subject_public_id', 'Select a subject configured for this examination.');
        if ($data['exam_date'] < $exam->starts_on->toDateString() || $data['exam_date'] > $exam->ends_on->toDateString()) {
            throw $this->validation('exam_date', 'Schedule date must fall within the examination date range.');
        }
        if ($data['ends_at'] <= $data['starts_at']) throw $this->validation('ends_at', 'End time must be after start time.');

        $class = $configured->academicClass;
        $section = $configured->section;
        $conflict = ExaminationSchedule::query()
            ->where('institution_id', $institution->id)
            ->where('examination_id', $exam->id)
            ->where('academic_class_id', $class->id)
            ->where('exam_date', $data['exam_date'])
            ->where('status', 'scheduled')
            ->where(function ($query) use ($data): void {
                $query->where('starts_at', '<', $data['ends_at'])
                    ->where('ends_at', '>', $data['starts_at']);
            })
            ->exists();
        if ($conflict) throw ValidationException::withMessages(['starts_at' => 'This class already has a conflicting examination schedule.']);

        return DB::transaction(function () use ($institution, $actor, $exam, $configured, $class, $section, $data, $request): ExaminationSchedule {
            $schedule = ExaminationSchedule::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'examination_id' => $exam->id,
                'examination_subject_id' => $configured->id,
                'academic_class_id' => $class->id,
                'academic_section_id' => $section?->id,
                'exam_date' => $data['exam_date'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'venue' => $data['venue'] ?? null,
                'instructions' => $data['instructions'] ?? null,
                'status' => $data['status'] ?? 'scheduled',
            ]);
            $this->auditLogger->record('examination.schedule_created', $actor, $institution, $schedule, ['examination_id' => $exam->public_id], $request);
            return $schedule->load(['examinationSubject.subject', 'academicClass', 'section']);
        });
    }

    public function eligibleMarks(Institution $institution, User $actor, string $examId, string $subjectId, array $filters): array
    {
        $exam = $this->findExam($institution, $examId);
        $subject = ExaminationSubject::query()
            ->where('institution_id', $institution->id)
            ->where('examination_id', $exam->id)
            ->where('public_id', $subjectId)
            ->with(['subject', 'academicClass', 'section'])
            ->first();
        if ($subject === null) throw new NotFoundHttpException('Examination subject not found.');

        $this->ensureTeacherAssignment($actor, $institution, $exam, $subject);

        $students = StudentEnrollment::query()
            ->where('institution_id', $institution->id)
            ->where('academic_session_id', $exam->academic_session_id)
            ->where('class_id', $subject->academic_class_id)
            ->when($subject->academic_section_id, fn ($q) => $q->where('section_id', $subject->academic_section_id))
            ->where('status', 'active')
            ->with('student')
            ->orderBy('roll_number')
            ->paginate((int) ($filters['per_page'] ?? 100))
            ->withQueryString();

        $enrollmentIds = $students->getCollection()->pluck('id');
        $existing = StudentExaminationMark::query()
            ->where('institution_id', $institution->id)
            ->where('examination_subject_id', $subject->id)
            ->whereIn('student_enrollment_id', $enrollmentIds)
            ->get()->keyBy('student_enrollment_id');

        $missing = 0;
        $rows = $students->getCollection()->map(function (StudentEnrollment $enrollment) use ($existing, &$missing): array {
            $mark = $existing->get($enrollment->id);
            if ($mark === null) $missing++;
            return [
                'enrollment_id' => $enrollment->public_id,
                'student_id' => $enrollment->student->public_id,
                'student_number' => $enrollment->student->student_number,
                'student_name' => $enrollment->student->full_name,
                'roll_number' => $enrollment->roll_number,
                'mark_id' => $mark?->public_id,
                'marks_obtained' => $mark?->marks_obtained,
                'result_status' => $mark?->result_status ?? 'present',
                'remarks' => $mark?->remarks,
                'workflow_status' => $mark?->workflow_status ?? 'draft',
            ];
        })->values();

        return [
            'examination' => $this->examSummary($exam),
            'subject' => [
                'id' => $subject->public_id,
                'name' => $subject->subject->name,
                'class' => $subject->academicClass->name,
                'section' => $subject->section?->name,
                'full_marks' => (float) $subject->full_marks,
                'pass_marks' => (float) $subject->pass_marks,
                'theory_marks' => $subject->theory_marks !== null ? (float) $subject->theory_marks : null,
                'practical_marks' => $subject->practical_marks !== null ? (float) $subject->practical_marks : null,
                'internal_marks' => $subject->internal_marks !== null ? (float) $subject->internal_marks : null,
            ],
            'data' => $rows,
            'missing_marks' => $missing,
            'meta' => [
                'current_page' => $students->currentPage(),
                'last_page' => $students->lastPage(),
                'per_page' => $students->perPage(),
                'total' => $students->total(),
            ],
        ];
    }

    public function markSheet(Institution $institution, User $actor, string $examId, string $subjectId): array
    {
        $exam = $this->findExam($institution, $examId);
        $subject = ExaminationSubject::query()
            ->where('institution_id', $institution->id)
            ->where('examination_id', $exam->id)
            ->where('public_id', $subjectId)
            ->with(['subject', 'academicClass', 'section'])
            ->first();
        if ($subject === null) throw new NotFoundHttpException('Examination subject not found.');

        $this->ensureTeacherAssignment($actor, $institution, $exam, $subject);

        $enrollments = StudentEnrollment::query()
            ->where('institution_id', $institution->id)
            ->where('academic_session_id', $exam->academic_session_id)
            ->where('class_id', $subject->academic_class_id)
            ->when($subject->academic_section_id, fn ($q) => $q->where('section_id', $subject->academic_section_id))
            ->where('status', 'active')
            ->with('student')
            ->orderBy('roll_number')
            ->orderBy('id')
            ->get();

        $marks = StudentExaminationMark::query()
            ->where('institution_id', $institution->id)
            ->where('examination_subject_id', $subject->id)
            ->whereIn('student_enrollment_id', $enrollments->pluck('id'))
            ->get()->keyBy('student_enrollment_id');

        $rows = $enrollments->map(static function (StudentEnrollment $enrollment) use ($marks): array {
            $mark = $marks->get($enrollment->id);
            return [
                'student_number' => $enrollment->student->student_number,
                'student_name' => $enrollment->student->full_name,
                'roll_number' => $enrollment->roll_number,
                'marks_obtained' => $mark?->marks_obtained,
                'result_status' => $mark?->result_status ?? 'present',
                'workflow_status' => $mark?->workflow_status ?? 'draft',
                'remarks' => $mark?->remarks,
            ];
        })->values();

        return [
            'examination' => $this->examSummary($exam),
            'subject' => [
                'name' => $subject->subject->name,
                'class' => $subject->academicClass->name,
                'section' => $subject->section?->name,
                'full_marks' => (float) $subject->full_marks,
                'pass_marks' => (float) $subject->pass_marks,
            ],
            'rows' => $rows,
        ];
    }

    public function saveMarks(Institution $institution, User $actor, string $examId, string $subjectId, array $items, Request $request): array
    {
        $exam = $this->findExam($institution, $examId);
        $subject = ExaminationSubject::query()->where('institution_id', $institution->id)->where('examination_id', $exam->id)->where('public_id', $subjectId)->with(['subject', 'academicClass', 'section'])->first();
        if ($subject === null) throw new NotFoundHttpException('Examination subject not found.');
        $this->ensureTeacherAssignment($actor, $institution, $exam, $subject);

        $saved = DB::transaction(function () use ($institution, $actor, $exam, $subject, $items, $request): array {
            $count = 0;
            foreach ($items as $item) {
                $enrollment = StudentEnrollment::query()
                    ->where('institution_id', $institution->id)
                    ->where('academic_session_id', $exam->academic_session_id)
                    ->where('class_id', $subject->academic_class_id)
                    ->when($subject->academic_section_id, fn ($q) => $q->where('section_id', $subject->academic_section_id))
                    ->where('status', 'active')
                    ->where('public_id', $item['student_enrollment_public_id'])
                    ->with('student')
                    ->first();
                if ($enrollment === null) throw $this->validation('items', 'One or more students are not actively enrolled for this examination.');

                $resultStatus = $item['result_status'] ?? 'present';
                $marks = $item['marks_obtained'] ?? null;
                if ($resultStatus === 'present') {
                    if ($marks === null) throw $this->validation('items', 'Present students require numeric marks.');
                    $marks = (float) $marks;
                    if ($marks < 0 || $marks > (float) $subject->full_marks) {
                        throw $this->validation('items', 'Marks must be between zero and the configured full marks.');
                    }
                } else {
                    $marks = null;
                }

                $mark = StudentExaminationMark::query()
                    ->where('institution_id', $institution->id)
                    ->where('examination_subject_id', $subject->id)
                    ->where('student_id', $enrollment->student_id)
                    ->first();
                if ($mark !== null && in_array($mark->workflow_status, ['approved'], true)) {
                    $result = StudentExaminationResult::query()->where('institution_id', $institution->id)->where('examination_id', $exam->id)->where('student_id', $enrollment->student_id)->first();
                    if ($result !== null && $result->published_at !== null) {
                        throw ValidationException::withMessages(['marks' => 'Published results cannot be edited through marks entry.']);
                    }
                }

                if ($mark === null) {
                    $mark = StudentExaminationMark::query()->create([
                        'public_id' => (string) Str::ulid(),
                        'institution_id' => $institution->id,
                        'examination_id' => $exam->id,
                        'examination_subject_id' => $subject->id,
                        'student_id' => $enrollment->student_id,
                        'student_enrollment_id' => $enrollment->id,
                        'entered_by' => $actor->id,
                        'marks_obtained' => $marks,
                        'result_status' => $resultStatus,
                        'remarks' => $item['remarks'] ?? null,
                        'workflow_status' => 'draft',
                    ]);
                } elseif ($mark->workflow_status === 'rejected') {
                    $mark->workflow_status = 'draft';
                }
                $before = $mark->only(['marks_obtained', 'result_status', 'remarks', 'workflow_status']);
                $mark->fill([
                    'marks_obtained' => $marks,
                    'result_status' => $resultStatus,
                    'remarks' => $item['remarks'] ?? null,
                    'entered_by' => $mark->entered_by ?? $actor->id,
                    'workflow_status' => 'draft',
                ]);
                $mark->save();
                $count++;
                $this->auditLogger->record('examination.marks_saved', $actor, $institution, $mark, ['before' => $before, 'after' => $mark->only(['marks_obtained', 'result_status', 'remarks', 'workflow_status'])], $request);
            }
            return ['saved' => $count];
        });
        return $saved;
    }

    public function submitMarks(Institution $institution, User $actor, string $examId, string $subjectId, Request $request): array
    {
        $exam = $this->findExam($institution, $examId);
        $subject = ExaminationSubject::query()->where('institution_id', $institution->id)->where('examination_id', $exam->id)->where('public_id', $subjectId)->first();
        if ($subject === null) throw new NotFoundHttpException('Examination subject not found.');
        $this->ensureTeacherAssignment($actor, $institution, $exam, $subject);
        $eligible = StudentEnrollment::query()->where('institution_id', $institution->id)->where('academic_session_id', $exam->academic_session_id)->where('class_id', $subject->academic_class_id)->when($subject->academic_section_id, fn ($q) => $q->where('section_id', $subject->academic_section_id))->where('status', 'active')->pluck('id');
        $marks = StudentExaminationMark::query()->where('institution_id', $institution->id)->where('examination_subject_id', $subject->id)->whereIn('student_enrollment_id', $eligible)->get();
        if ($marks->count() !== $eligible->count()) throw ValidationException::withMessages(['marks' => 'Missing marks prevent submission.']);
        foreach ($marks as $mark) {
            if ($mark->workflow_status === 'approved') continue;
            if ($mark->entered_by === $actor->id) {
                // Submission is valid; independent approval is enforced by approval endpoint.
            }
        }
        DB::transaction(function () use ($institution, $actor, $subject, $marks, $request): void {
            foreach ($marks as $mark) {
                $mark->workflow_status = 'submitted';
                $mark->submitted_at = now();
                $mark->save();
                $this->auditLogger->record('examination.marks_submitted', $actor, $institution, $mark, ['examination_subject_id' => $subject->public_id], $request);
            }
        });
        return ['submitted' => $marks->count()];
    }

    public function decideMarks(Institution $institution, User $actor, string $examId, string $subjectId, string $decision, ?string $reason, Request $request): array
    {
        if (! in_array($decision, ['approve', 'reject'], true)) throw ValidationException::withMessages(['decision' => 'Invalid marks decision.']);
        $exam = $this->findExam($institution, $examId);
        $subject = ExaminationSubject::query()->where('institution_id', $institution->id)->where('examination_id', $exam->id)->where('public_id', $subjectId)->first();
        if ($subject === null) throw new NotFoundHttpException('Examination subject not found.');
        $marks = StudentExaminationMark::query()->where('institution_id', $institution->id)->where('examination_subject_id', $subject->id)->where('workflow_status', 'submitted')->get();
        if ($marks->isEmpty()) throw ValidationException::withMessages(['marks' => 'No submitted marks are available for review.']);
        DB::transaction(function () use ($institution, $actor, $subject, $marks, $decision, $reason, $request): void {
            foreach ($marks as $mark) {
                $mark->workflow_status = $decision === 'approve' ? 'approved' : 'rejected';
                $mark->reviewed_by = $actor->id;
                $mark->reviewed_at = now();
                $mark->review_reason = $reason;
                $mark->save();
                $this->auditLogger->record('examination.marks_'.$decision.'d', $actor, $institution, $mark, ['subject_id' => $subject->public_id, 'reason' => $reason], $request);
            }
        });
        return ['updated' => $marks->count(), 'decision' => $decision === 'approve' ? 'approved' : 'rejected'];
    }

    public function gradingSystems(Institution $institution): array
    {
        return GradingSystem::query()
            ->where('institution_id', $institution->id)
            ->with('ranges')
            ->orderBy('name')
            ->get()
            ->map(fn (GradingSystem $system): array => [
                'id' => $system->public_id,
                'name' => $system->name,
                'pass_percentage' => (float) $system->pass_percentage,
                'is_default' => $system->is_default,
                'status' => $system->status,
                'ranges' => $system->ranges->map(fn (GradingRange $range): array => [
                    'id' => $range->public_id,
                    'min_percentage' => (float) $range->min_percentage,
                    'max_percentage' => (float) $range->max_percentage,
                    'letter_grade' => $range->letter_grade,
                    'grade_point' => (float) $range->grade_point,
                    'is_pass' => $range->is_pass,
                    'sort_order' => $range->sort_order,
                ])->values(),
            ])
            ->values()
            ->all();
    }

    public function saveGradingSystem(Institution $institution, User $actor, array $data, Request $request): GradingSystem
    {
        $ranges = $data['ranges'];
        usort($ranges, fn (array $a, array $b): int => (float) $b['min_percentage'] <=> (float) $a['min_percentage']);
        foreach ($ranges as $index => $range) {
            if ((float) $range['min_percentage'] > (float) $range['max_percentage']) {
                throw $this->validation('ranges', 'Each grading range minimum must not exceed its maximum.');
            }
            for ($other = 0; $other < $index; $other++) {
                $current = $ranges[$other];
                if ((float) $range['min_percentage'] <= (float) $current['max_percentage']
                    && (float) $range['max_percentage'] >= (float) $current['min_percentage']) {
                    throw $this->validation('ranges', 'Grading ranges must not overlap.');
                }
            }
        }

        return DB::transaction(function () use ($institution, $actor, $data, $ranges, $request): GradingSystem {
            if (! empty($data['is_default'])) {
                GradingSystem::query()->where('institution_id', $institution->id)->update(['is_default' => false]);
            }
            $system = GradingSystem::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'name' => $data['name'],
                'pass_percentage' => $data['pass_percentage'] ?? 40,
                'is_default' => $data['is_default'] ?? false,
                'status' => $data['status'] ?? 'active',
            ]);
            foreach ($ranges as $sort => $range) {
                GradingRange::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'grading_system_id' => $system->id,
                    'min_percentage' => $range['min_percentage'],
                    'max_percentage' => $range['max_percentage'],
                    'letter_grade' => $range['letter_grade'],
                    'grade_point' => $range['grade_point'],
                    'is_pass' => $range['is_pass'] ?? true,
                    'sort_order' => $sort,
                ]);
            }
            $this->auditLogger->record('examination.grading_configured', $actor, $institution, $system, ['name' => $system->name], $request);
            return $system->load('ranges');
        });
    }

    public function calculate(Institution $institution, User $actor, string $examId, Request $request): array
    {
        $exam = $this->findExam($institution, $examId);
        $subjects = $exam->subjects()->with(['subject', 'academicClass', 'section'])->get();
        if ($subjects->isEmpty()) throw ValidationException::withMessages(['examination' => 'Configure at least one examination subject before calculation.']);

        $grading = GradingSystem::query()
            ->where('institution_id', $institution->id)
            ->where('status', 'active')
            ->where('is_default', true)
            ->with('ranges')
            ->first();

        $count = 0;
        $processed = [];
        DB::transaction(function () use ($institution, $actor, $exam, $subjects, $grading, $request, &$count, &$processed): void {
            foreach ($subjects as $subject) {
                $studentIds = StudentExaminationMark::query()
                    ->where('institution_id', $institution->id)
                    ->where('examination_subject_id', $subject->id)
                    ->where('workflow_status', 'approved')
                    ->pluck('student_id');
                if ($studentIds->isEmpty()) continue;

                $eligibleEnrollments = StudentEnrollment::query()
                    ->where('institution_id', $institution->id)
                    ->where('academic_session_id', $exam->academic_session_id)
                    ->where('class_id', $subject->academic_class_id)
                    ->when($subject->academic_section_id, fn ($q) => $q->where('section_id', $subject->academic_section_id))
                    ->where('status', 'active')
                    ->whereIn('student_id', $studentIds)
                    ->get();

                foreach ($eligibleEnrollments as $enrollment) {
                    if (isset($processed[$enrollment->student_id])) continue;
                    $applicableSubjects = $subjects->filter(fn (ExaminationSubject $item): bool =>
                        $item->academic_class_id === $enrollment->class_id
                        && ($item->academic_section_id === null || $item->academic_section_id === $enrollment->section_id));
                    $marks = StudentExaminationMark::query()
                        ->where('institution_id', $institution->id)
                        ->where('examination_id', $exam->id)
                        ->where('student_id', $enrollment->student_id)
                        ->whereIn('examination_subject_id', $applicableSubjects->pluck('id'))
                        ->get()
                        ->keyBy('examination_subject_id');
                    if ($marks->count() !== $applicableSubjects->count()) {
                        continue;
                    }
                    if ($marks->contains(fn (StudentExaminationMark $mark): bool => $mark->workflow_status !== 'approved')) {
                        continue;
                    }

                    $totalObtained = 0.0;
                    $totalFull = 0.0;
                    $points = [];
                    $failed = false;
                    $exception = false;

                    foreach ($applicableSubjects as $applicable) {
                        $mark = $marks->get($applicable->id);
                        $obtained = $mark->result_status === 'present' ? (float) $mark->marks_obtained : null;
                        $full = (float) $applicable->full_marks;
                        $totalFull += $full;
                        $percentage = null;
                        $letter = null;
                        $point = null;
                        $subjectStatus = 'failed';
                        if ($mark->result_status === 'absent') {
                            $subjectStatus = 'absent';
                            $failed = true;
                        } elseif ($mark->result_status === 'exempt') {
                            $subjectStatus = 'exempt';
                            $exception = true;
                        } else {
                            $totalObtained += $obtained ?? 0;
                            $percentage = $full > 0 ? round(($obtained / $full) * 100, 2) : 0;
                            $range = $this->findGrade($grading, $percentage);
                            $letter = $range?->letter_grade;
                            $point = $range ? (float) $range->grade_point : null;
                            $points[] = $point ?? 0;
                            $subjectStatus = $obtained >= (float) $applicable->pass_marks ? 'passed' : 'failed';
                            if ($subjectStatus === 'failed' && $applicable->is_compulsory) $failed = true;
                        }

                        $existingResult = StudentExaminationResult::query()
                            ->where('institution_id', $institution->id)
                            ->where('examination_id', $exam->id)
                            ->where('student_id', $enrollment->student_id)
                            ->first();
                        if ($existingResult !== null && $existingResult->published_at !== null) continue 2;
                    }

                    $percentage = $totalFull > 0 ? round(($totalObtained / $totalFull) * 100, 2) : 0;
                    $overallRange = $this->findGrade($grading, $percentage);
                    $gpa = $points !== [] ? round(array_sum($points) / count($points), 2) : null;
                    $passFail = $exception ? 'exception' : ($failed ? 'failed' : 'passed');

                    $result = StudentExaminationResult::query()->where([
                        'institution_id' => $institution->id,
                        'examination_id' => $exam->id,
                        'student_id' => $enrollment->student_id,
                    ])->first();
                    if ($result === null) {
                        $result = StudentExaminationResult::query()->create([
                            'public_id' => (string) Str::ulid(),
                            'institution_id' => $institution->id,
                            'examination_id' => $exam->id,
                            'student_id' => $enrollment->student_id,
                            'student_enrollment_id' => $enrollment->id,
                            'grading_system_id' => $grading?->id,
                        ]);
                    }
                    $result->fill([
                        'student_enrollment_id' => $enrollment->id,
                        'grading_system_id' => $grading?->id,
                        'total_obtained' => round($totalObtained, 2),
                        'total_full_marks' => round($totalFull, 2),
                        'percentage' => $percentage,
                        'gpa' => $gpa,
                        'overall_grade' => $overallRange?->letter_grade,
                        'result_status' => 'calculated',
                        'pass_fail_status' => $passFail,
                        'calculated_at' => now(),
                        'calculated_by' => $actor->id,
                    ]);
                    $result->save();
                    $result->subjects()->delete();
                    foreach ($applicableSubjects as $applicable) {
                        $mark = $marks->get($applicable->id);
                        $obtained = $mark->result_status === 'present' ? (float) $mark->marks_obtained : null;
                        $full = (float) $applicable->full_marks;
                        $subjectPercentage = $obtained !== null && $full > 0 ? round(($obtained / $full) * 100, 2) : null;
                        $range = $this->findGrade($grading, $subjectPercentage);
                        $subjectStatus = match ($mark->result_status) {
                            'absent' => 'absent',
                            'exempt' => 'exempt',
                            default => $obtained >= (float) $applicable->pass_marks ? 'passed' : 'failed',
                        };
                        StudentExaminationResultSubject::query()->create([
                            'institution_id' => $institution->id,
                            'result_id' => $result->id,
                            'examination_subject_id' => $applicable->id,
                            'marks_obtained' => $obtained,
                            'full_marks' => $full,
                            'percentage' => $subjectPercentage,
                            'letter_grade' => $range?->letter_grade,
                            'grade_point' => $range ? (float) $range->grade_point : null,
                            'result_status' => $subjectStatus,
                            'is_compulsory' => $applicable->is_compulsory,
                        ]);
                    }
                    $count++;
                    $processed[$enrollment->student_id] = true;
                    $this->auditLogger->record('examination.results_calculated', $actor, $institution, $result, ['examination_id' => $exam->public_id], $request);
                }
            }
        });
        return ['calculated' => $count];
    }

    public function preview(Institution $institution, string $examId): array
    {
        $exam = $this->findExam($institution, $examId);
        $results = StudentExaminationResult::query()
            ->where('institution_id', $institution->id)
            ->where('examination_id', $exam->id)
            ->with(['student', 'subjects.examinationSubject.subject', 'subjects.examinationSubject.academicClass'])
            ->orderBy('id')
            ->paginate(100)
            ->withQueryString();
        return [
            'examination' => $this->examSummary($exam),
            'data' => $results->getCollection()->map(fn (StudentExaminationResult $result): array => $this->resultSummary($result))->values(),
            'meta' => [
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
                'per_page' => $results->perPage(),
                'total' => $results->total(),
            ],
        ];
    }

    public function publish(Institution $institution, User $actor, string $examId, Request $request): array
    {
        $exam = $this->findExam($institution, $examId);
        $subjects = $exam->subjects()->get();
        foreach ($subjects as $subject) {
            $eligible = StudentEnrollment::query()
                ->where('institution_id', $institution->id)
                ->where('academic_session_id', $exam->academic_session_id)
                ->where('class_id', $subject->academic_class_id)
                ->when($subject->academic_section_id, fn ($q) => $q->where('section_id', $subject->academic_section_id))
                ->where('status', 'active')
                ->count();
            $approved = StudentExaminationMark::query()
                ->where('institution_id', $institution->id)
                ->where('examination_subject_id', $subject->id)
                ->where('workflow_status', 'approved')
                ->count();
            if ($approved !== $eligible) {
                throw ValidationException::withMessages(['marks' => 'All eligible student marks must be approved before publication.']);
            }
        }
        $count = 0;
        DB::transaction(function () use ($institution, $actor, $exam, $request, &$count): void {
            $results = StudentExaminationResult::query()
                ->where('institution_id', $institution->id)
                ->where('examination_id', $exam->id)
                ->where('result_status', 'calculated')
                ->get();
            if ($results->isEmpty()) throw ValidationException::withMessages(['results' => 'Calculate results before publication.']);
            foreach ($results as $result) {
                $result->result_status = 'published';
                $result->published_at = now();
                $result->published_by = $actor->id;
                $result->save();
                $count++;
                $this->auditLogger->record('examination.results_published', $actor, $institution, $result, ['examination_id' => $exam->public_id], $request);
            }
        });
        return ['published' => $count];
    }

    public function revise(Institution $institution, User $actor, string $examId, string $studentId, array $data, Request $request): StudentExaminationResult
    {
        $exam = $this->findExam($institution, $examId);
        $student = Student::query()->where('institution_id', $institution->id)->where('public_id', $studentId)->first();
        if ($student === null) throw new NotFoundHttpException('Student not found.');
        $result = StudentExaminationResult::query()
            ->where('institution_id', $institution->id)
            ->where('examination_id', $exam->id)
            ->where('student_id', $student->id)
            ->with('subjects')
            ->first();
        if ($result === null || $result->published_at === null) throw ValidationException::withMessages(['result' => 'Only a published result can be corrected.']);

        return DB::transaction(function () use ($institution, $actor, $exam, $student, $result, $data, $request): StudentExaminationResult {
            $previous = $result->load('subjects')->toArray();
            foreach ($data['subjects'] as $correction) {
                $subject = $result->subjects()->whereHas('examinationSubject', fn ($q) => $q->where('public_id', $correction['examination_subject_public_id']))->first();
                if ($subject === null) throw $this->validation('subjects', 'A corrected subject is not part of this result.');
                $marks = $correction['marks_obtained'];
                $subjectConfig = $subject->examinationSubject;
                if ($marks !== null && ((float) $marks < 0 || (float) $marks > (float) $subjectConfig->full_marks)) {
                    throw $this->validation('subjects', 'Corrected marks exceed the configured maximum.');
                }
                $subject->marks_obtained = $marks;
                $subject->percentage = $marks !== null ? round(((float) $marks / (float) $subject->full_marks) * 100, 2) : null;
                $subject->result_status = $correction['result_status'] ?? ($marks !== null && (float) $marks >= (float) $subjectConfig->pass_marks ? 'passed' : 'failed');
                $subject->save();
                $mark = StudentExaminationMark::query()->where('institution_id', $institution->id)
                    ->where('examination_id', $exam->id)
                    ->where('examination_subject_id', $subjectConfig->id)
                    ->where('student_id', $student->id)
                    ->first();
                if ($mark !== null) {
                    $mark->marks_obtained = $marks;
                    $mark->result_status = $correction['result_status'] === 'exempt' ? 'exempt' : 'present';
                    $mark->save();
                }
            }
            $result->result_status = 'revised';
            $result->calculated_at = now();
            $result->calculated_by = $actor->id;
            $result->save();
            StudentExaminationResultRevision::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'result_id' => $result->id,
                'created_by' => $actor->id,
                'reason' => $data['reason'],
                'previous_snapshot' => $previous,
                'corrected_snapshot' => $result->load('subjects')->toArray(),
            ]);
            $this->auditLogger->record('examination.result_revised', $actor, $institution, $result, ['reason' => $data['reason']], $request);
            return $result->load(['student', 'subjects.examinationSubject.subject']);
        });
    }

    public function studentPublishedResults(Institution $institution, User $actor, string $studentId, array $roleContext): array
    {
        $student = Student::query()->where('institution_id', $institution->id)->where('public_id', $studentId)->first();
        if ($student === null) throw new NotFoundHttpException('Student not found.');
        $isOwn = $student->email !== null
            && strcasecmp($student->email, $actor->email) === 0;
        $isLinkedGuardian = ! $isOwn && DB::table('student_guardians')
            ->join('guardians', 'guardians.id', '=', 'student_guardians.guardian_id')
            ->where('student_guardians.institution_id', $institution->id)
            ->where('student_guardians.student_id', $student->id)
            ->whereRaw('LOWER(guardians.email) = LOWER(?)', [$actor->email])
            ->exists();
        if (! $isOwn && ! $isLinkedGuardian) throw new NotFoundHttpException('Student result not found.');

        return StudentExaminationResult::query()
            ->where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('result_status', 'published')
            ->with(['examination.academicYear', 'subjects.examinationSubject.subject'])
            ->orderByDesc('published_at')
            ->get()
            ->map(fn (StudentExaminationResult $result): array => $this->resultSummary($result))
            ->values()
            ->all();
    }

    public function publishedResultsForUser(Institution $institution, User $actor): array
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
            return [];
        }

        return StudentExaminationResult::query()
            ->where('institution_id', $institution->id)
            ->whereIn('student_id', $studentIds)
            ->where('result_status', 'published')
            ->with(['student', 'examination.academicYear', 'subjects.examinationSubject.subject'])
            ->orderByDesc('published_at')
            ->get()
            ->map(fn (StudentExaminationResult $result): array => $this->resultSummary($result))
            ->values()
            ->all();
    }

    public function report(Institution $institution, string $examId): array
    {
        $exam = $this->findExam($institution, $examId);
        $results = StudentExaminationResult::query()
            ->where('institution_id', $institution->id)
            ->where('examination_id', $exam->id)
            ->with(['student', 'subjects'])
            ->get();
        $missingMarks = StudentExaminationMark::query()
            ->where('institution_id', $institution->id)
            ->where('examination_id', $exam->id)
            ->whereNull('marks_obtained')
            ->where('result_status', 'present')
            ->count();
        $gradeDistribution = $results->groupBy(fn (StudentExaminationResult $result): string => $result->overall_grade ?? 'N/A')
            ->map->count();
        $participating = $results->count();
        $passed = $results->where('pass_fail_status', 'passed')->count();
        $failed = $results->where('pass_fail_status', 'failed')->count();

        return [
            'examination' => $this->examSummary($exam),
            'statistics' => [
                'participating_students' => $participating,
                'passed_students' => $passed,
                'failed_students' => $failed,
                'pass_percentage' => $participating > 0 ? round(($passed / $participating) * 100, 2) : 0,
                'missing_marks' => $missingMarks,
                'grade_distribution' => $gradeDistribution,
            ],
        ];
    }

    private function ensureTeacherAssignment(User $actor, Institution $institution, Examination $exam, ExaminationSubject $subject): void
    {
        $institutionAdmin = $actor->memberships()
            ->where('institution_id', $institution->id)
            ->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('slug', 'institution_admin'))
            ->exists();
        if ($institutionAdmin) return;

        $employee = Employee::query()
            ->where('institution_id', $institution->id)
            ->where('user_id', $actor->id)
            ->where('status', 'active')
            ->first();
        if ($employee === null) throw new NotFoundHttpException('Examination subject not found.');

        $assigned = EmployeeTeachingAssignment::query()
            ->where('institution_id', $institution->id)
            ->where('employee_id', $employee->id)
            ->where('academic_session_id', $exam->academic_session_id)
            ->where('class_id', $subject->academic_class_id)
            ->where('subject_id', $subject->subject_id)
            ->when($subject->academic_section_id, fn ($q) => $q->where('section_id', $subject->academic_section_id))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString()))
            ->exists();
        if (! $assigned) throw new NotFoundHttpException('Examination subject not found.');
    }

    private function findGrade(?GradingSystem $grading, ?float $percentage): ?GradingRange
    {
        if ($grading === null || $percentage === null) return null;
        return $grading->ranges
            ->first(fn (GradingRange $range): bool =>
                $percentage >= (float) $range->min_percentage
                && $percentage <= (float) $range->max_percentage);
    }

    private function validateMarks(array $data): void
    {
        $full = (float) $data['full_marks'];
        $pass = (float) $data['pass_marks'];
        if ($full <= 0 || $pass < 0 || $pass > $full) {
            throw $this->validation('pass_marks', 'Pass marks must be valid and not exceed full marks.');
        }
        foreach (['theory_marks', 'practical_marks', 'internal_marks'] as $field) {
            if (isset($data[$field]) && (float) $data[$field] < 0) {
                throw $this->validation($field, 'Marks cannot be negative.');
            }
        }
        $components = array_sum(array_map(
            fn (string $field): float => isset($data[$field]) ? (float) $data[$field] : 0,
            ['theory_marks', 'practical_marks', 'internal_marks'],
        ));
        if ($components > $full) throw $this->validation('theory_marks', 'Configured mark components cannot exceed full marks.');
    }

    private function examSummary(Examination $exam): array
    {
        return [
            'id' => $exam->public_id,
            'name' => $exam->name,
            'exam_type' => $exam->exam_type,
            'starts_on' => $exam->starts_on->toDateString(),
            'ends_on' => $exam->ends_on->toDateString(),
            'status' => $exam->status,
            'instructions' => $exam->instructions,
            'academic_year' => $exam->academicYear?->name,
            'academic_session' => $exam->academicSession?->name,
        ];
    }

    private function resultSummary(StudentExaminationResult $result): array
    {
        return [
            'id' => $result->public_id,
            'student' => [
                'id' => $result->student->public_id,
                'student_number' => $result->student->student_number,
                'full_name' => $result->student->full_name,
            ],
            'examination' => [
                'id' => $result->examination->public_id,
                'name' => $result->examination->name,
                'exam_type' => $result->examination->exam_type,
            ],
            'total_obtained' => (float) $result->total_obtained,
            'total_full_marks' => (float) $result->total_full_marks,
            'percentage' => (float) $result->percentage,
            'gpa' => $result->gpa !== null ? (float) $result->gpa : null,
            'overall_grade' => $result->overall_grade,
            'result_status' => $result->result_status,
            'pass_fail_status' => $result->pass_fail_status,
            'published_at' => $result->published_at?->toIso8601String(),
            'subjects' => $result->subjects->map(fn (StudentExaminationResultSubject $subject): array => [
                'subject' => $subject->examinationSubject->subject->name,
                'marks_obtained' => $subject->marks_obtained !== null ? (float) $subject->marks_obtained : null,
                'full_marks' => (float) $subject->full_marks,
                'percentage' => $subject->percentage !== null ? (float) $subject->percentage : null,
                'letter_grade' => $subject->letter_grade,
                'grade_point' => $subject->grade_point !== null ? (float) $subject->grade_point : null,
                'result_status' => $subject->result_status,
            ])->values(),
        ];
    }

    private function validation(string $field, string $message): ValidationException
    {
        return ValidationException::withMessages([$field => $message]);
    }
}
