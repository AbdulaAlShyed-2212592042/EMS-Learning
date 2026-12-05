<?php

namespace App\Http\Controllers;

use App\Models\AcademicClass;
use App\Models\AcademicSection;
use App\Models\AcademicSession;
use App\Models\AcademicSubject;
use App\Models\ClassRoutine;
use App\Models\ClassroomAssignment;
use App\Models\Employee;
use App\Models\Institution;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class ClassroomController
{
    public function routines(Request $request): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'academic_session' => ['nullable', 'string', 'size:26'],
            'class' => ['nullable', 'string', 'size:26'],
            'day_of_week' => ['nullable', 'integer', 'between:1,7'],
        ]);
        $query = ClassRoutine::query()
            ->where('institution_id', $institution->id)
            ->with(['academicSession', 'academicClass', 'section', 'subject', 'employee']);
        if (! empty($data['academic_session'])) {
            $query->whereHas('academicSession', fn ($q) => $q->where('public_id', $data['academic_session']));
        }
        if (! empty($data['class'])) {
            $query->whereHas('academicClass', fn ($q) => $q->where('public_id', $data['class']));
        }
        if (! empty($data['day_of_week'])) {
            $query->where('day_of_week', $data['day_of_week']);
        }
        $page = $query->orderBy('day_of_week')->orderBy('starts_at')->paginate(100)->withQueryString();
        return response()->json([
            'data' => $page->getCollection()->map(fn (ClassRoutine $routine): array => $this->routineSummary($routine))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function storeRoutine(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $this->institution($request);
        $this->requireWritePermission($request);
        $data = $request->validate([
            'academic_session_public_id' => ['required', 'string', 'size:26'],
            'class_public_id' => ['required', 'string', 'size:26'],
            'section_public_id' => ['nullable', 'string', 'size:26'],
            'subject_public_id' => ['required', 'string', 'size:26'],
            'employee_public_id' => ['nullable', 'string', 'size:26'],
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'room' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
        if ($data['ends_at'] <= $data['starts_at']) {
            throw ValidationException::withMessages(['ends_at' => 'End time must be after start time.']);
        }
        $session = AcademicSession::query()->where('institution_id', $institution->id)->where('public_id', $data['academic_session_public_id'])->first();
        $class = AcademicClass::query()->where('institution_id', $institution->id)->where('public_id', $data['class_public_id'])->first();
        $subject = AcademicSubject::query()->where('institution_id', $institution->id)->where('public_id', $data['subject_public_id'])->first();
        if ($session === null) throw ValidationException::withMessages(['academic_session_public_id' => 'Select a valid academic session.']);
        if ($class === null) throw ValidationException::withMessages(['class_public_id' => 'Select a valid class.']);
        if ($subject === null) throw ValidationException::withMessages(['subject_public_id' => 'Select a valid subject.']);
        $section = null;
        if (! empty($data['section_public_id'])) {
            $section = AcademicSection::query()->where('institution_id', $institution->id)->where('class_id', $class->id)->where('public_id', $data['section_public_id'])->first();
            if ($section === null) throw ValidationException::withMessages(['section_public_id' => 'Select a section belonging to the class.']);
        }
        $employee = null;
        if (! empty($data['employee_public_id'])) {
            $employee = Employee::query()->where('institution_id', $institution->id)->where('status', 'active')->where('public_id', $data['employee_public_id'])->first();
            if ($employee === null) throw ValidationException::withMessages(['employee_public_id' => 'Select an active employee.']);
        }

        $routine = DB::transaction(function () use ($institution, $request, $auditLogger, $session, $class, $section, $subject, $employee, $data): ClassRoutine {
            $conflict = ClassRoutine::query()
                ->where('institution_id', $institution->id)
                ->where('academic_session_id', $session->id)
                ->where('class_id', $class->id)
                ->where('section_id', $section?->id)
                ->where('day_of_week', $data['day_of_week'])
                ->where('status', 'active')
                ->where('starts_at', '<', $data['ends_at'])
                ->where('ends_at', '>', $data['starts_at'])
                ->exists();
            if ($conflict) throw ValidationException::withMessages(['starts_at' => 'This class/section already has a conflicting routine period.']);

            $routine = ClassRoutine::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'academic_session_id' => $session->id,
                'class_id' => $class->id,
                'section_id' => $section?->id,
                'subject_id' => $subject->id,
                'employee_id' => $employee?->id,
                'day_of_week' => $data['day_of_week'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'room' => $data['room'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => $data['status'] ?? 'active',
                'created_by' => $request->user()->id,
            ]);
            $auditLogger->record('classroom.routine_created', $request->user(), $institution, $routine, ['day_of_week' => $routine->day_of_week], $request);
            return $routine->load(['academicSession', 'academicClass', 'section', 'subject', 'employee']);
        });
        return response()->json(['data' => $this->routineSummary($routine)], 201);
    }

    public function updateRoutine(string $routine, Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $this->institution($request);
        $this->requireWritePermission($request);
        $record = ClassRoutine::query()->where('institution_id', $institution->id)->where('public_id', $routine)->first();
        if ($record === null) throw new NotFoundHttpException('Routine not found.');
        $data = $request->validate([
            'day_of_week' => ['sometimes', 'integer', 'between:1,7'],
            'starts_at' => ['sometimes', 'date_format:H:i'],
            'ends_at' => ['sometimes', 'date_format:H:i'],
            'room' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
        if ($data === []) throw ValidationException::withMessages(['routine' => 'At least one field must be provided.']);
        $starts = $data['starts_at'] ?? $record->starts_at;
        $ends = $data['ends_at'] ?? $record->ends_at;
        if ($ends <= $starts) throw ValidationException::withMessages(['ends_at' => 'End time must be after start time.']);
        $before = $record->only(['day_of_week', 'starts_at', 'ends_at', 'room', 'notes', 'status']);
        $record->fill($data);
        $record->save();
        $auditLogger->record('classroom.routine_updated', $request->user(), $institution, $record, ['before' => $before, 'after' => $record->only(['day_of_week', 'starts_at', 'ends_at', 'room', 'notes', 'status'])], $request);
        return response()->json(['data' => $this->routineSummary($record->load(['academicSession', 'academicClass', 'section', 'subject', 'employee']))]);
    }

    public function assignments(Request $request): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'academic_session' => ['nullable', 'string', 'size:26'],
            'class' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', 'in:draft,published,closed'],
        ]);
        $query = ClassroomAssignment::query()
            ->where('institution_id', $institution->id)
            ->with(['academicSession', 'academicClass', 'section', 'subject', 'employee']);
        if (! empty($data['academic_session'])) $query->whereHas('academicSession', fn ($q) => $q->where('public_id', $data['academic_session']));
        if (! empty($data['class'])) $query->whereHas('academicClass', fn ($q) => $q->where('public_id', $data['class']));
        if (! empty($data['status'])) $query->where('status', $data['status']);
        $page = $query->orderByDesc('assigned_on')->paginate(25)->withQueryString();
        return response()->json([
            'data' => $page->getCollection()->map(fn (ClassroomAssignment $assignment): array => $this->assignmentSummary($assignment))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function storeAssignment(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $this->institution($request);
        $this->requireWritePermission($request);
        $data = $request->validate([
            'academic_session_public_id' => ['required', 'string', 'size:26'],
            'class_public_id' => ['required', 'string', 'size:26'],
            'section_public_id' => ['nullable', 'string', 'size:26'],
            'subject_public_id' => ['required', 'string', 'size:26'],
            'employee_public_id' => ['nullable', 'string', 'size:26'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:10000'],
            'assigned_on' => ['required', 'date_format:Y-m-d'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:assigned_on'],
            'status' => ['sometimes', 'in:draft,published,closed'],
        ]);
        $session = AcademicSession::query()->where('institution_id', $institution->id)->where('public_id', $data['academic_session_public_id'])->first();
        $class = AcademicClass::query()->where('institution_id', $institution->id)->where('public_id', $data['class_public_id'])->first();
        $subject = AcademicSubject::query()->where('institution_id', $institution->id)->where('public_id', $data['subject_public_id'])->first();
        if ($session === null) throw ValidationException::withMessages(['academic_session_public_id' => 'Select a valid academic session.']);
        if ($class === null) throw ValidationException::withMessages(['class_public_id' => 'Select a valid class.']);
        if ($subject === null) throw ValidationException::withMessages(['subject_public_id' => 'Select a valid subject.']);
        $section = null;
        if (! empty($data['section_public_id'])) {
            $section = AcademicSection::query()->where('institution_id', $institution->id)->where('class_id', $class->id)->where('public_id', $data['section_public_id'])->first();
            if ($section === null) throw ValidationException::withMessages(['section_public_id' => 'Select a section belonging to the class.']);
        }
        $employee = null;
        if (! empty($data['employee_public_id'])) {
            $employee = Employee::query()->where('institution_id', $institution->id)->where('status', 'active')->where('public_id', $data['employee_public_id'])->first();
            if ($employee === null) throw ValidationException::withMessages(['employee_public_id' => 'Select an active employee.']);
        }
        $assignment = DB::transaction(function () use ($institution, $request, $auditLogger, $session, $class, $section, $subject, $employee, $data): ClassroomAssignment {
            $assignment = ClassroomAssignment::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'academic_session_id' => $session->id,
                'class_id' => $class->id,
                'section_id' => $section?->id,
                'subject_id' => $subject->id,
                'employee_id' => $employee?->id,
                'title' => trim($data['title']),
                'description' => $data['description'] ?? null,
                'assigned_on' => $data['assigned_on'],
                'due_on' => $data['due_on'],
                'status' => $data['status'] ?? 'published',
                'created_by' => $request->user()->id,
            ]);
            $auditLogger->record('classroom.assignment_created', $request->user(), $institution, $assignment, ['title' => $assignment->title], $request);
            return $assignment->load(['academicSession', 'academicClass', 'section', 'subject', 'employee']);
        });
        return response()->json(['data' => $this->assignmentSummary($assignment)], 201);
    }

    public function updateAssignment(string $assignment, Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $this->institution($request);
        $this->requireWritePermission($request);
        $record = ClassroomAssignment::query()->where('institution_id', $institution->id)->where('public_id', $assignment)->first();
        if ($record === null) throw new NotFoundHttpException('Assignment not found.');
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'assigned_on' => ['sometimes', 'date_format:Y-m-d'],
            'due_on' => ['sometimes', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'in:draft,published,closed'],
        ]);
        if ($data === []) throw ValidationException::withMessages(['assignment' => 'At least one field must be provided.']);
        $assigned = $data['assigned_on'] ?? $record->assigned_on->toDateString();
        $due = $data['due_on'] ?? $record->due_on->toDateString();
        if ($due < $assigned) throw ValidationException::withMessages(['due_on' => 'Due date must be on or after the assigned date.']);
        $before = $record->only(['title', 'description', 'assigned_on', 'due_on', 'status']);
        $record->fill($data);
        $record->save();
        $auditLogger->record('classroom.assignment_updated', $request->user(), $institution, $record, ['before' => $before, 'after' => $record->only(['title', 'description', 'assigned_on', 'due_on', 'status'])], $request);
        return response()->json(['data' => $this->assignmentSummary($record->load(['academicSession', 'academicClass', 'section', 'subject', 'employee']))]);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }

    private function requireWritePermission(Request $request): void
    {
        $membership = $request->attributes->get('currentMembership');
        $roleSlugs = $membership === null
            ? collect()
            : $membership->roles()->pluck('slug');
        if (! $roleSlugs->contains('institution_admin') && ! $roleSlugs->contains('teacher')) {
            throw new AccessDeniedHttpException('This action is unauthorized.');
        }
    }

    private function routineSummary(ClassRoutine $routine): array
    {
        return [
            'id' => $routine->public_id,
            'academic_session' => ['id' => $routine->academicSession->public_id, 'name' => $routine->academicSession->name],
            'class' => ['id' => $routine->academicClass->public_id, 'name' => $routine->academicClass->name],
            'section' => $routine->section ? ['id' => $routine->section->public_id, 'name' => $routine->section->name] : null,
            'subject' => ['id' => $routine->subject->public_id, 'name' => $routine->subject->name],
            'employee' => $routine->employee ? ['id' => $routine->employee->public_id, 'name' => $routine->employee->full_name] : null,
            'day_of_week' => $routine->day_of_week,
            'starts_at' => $routine->starts_at,
            'ends_at' => $routine->ends_at,
            'room' => $routine->room,
            'notes' => $routine->notes,
            'status' => $routine->status,
        ];
    }

    private function assignmentSummary(ClassroomAssignment $assignment): array
    {
        return [
            'id' => $assignment->public_id,
            'academic_session' => ['id' => $assignment->academicSession->public_id, 'name' => $assignment->academicSession->name],
            'class' => ['id' => $assignment->academicClass->public_id, 'name' => $assignment->academicClass->name],
            'section' => $assignment->section ? ['id' => $assignment->section->public_id, 'name' => $assignment->section->name] : null,
            'subject' => ['id' => $assignment->subject->public_id, 'name' => $assignment->subject->name],
            'employee' => $assignment->employee ? ['id' => $assignment->employee->public_id, 'name' => $assignment->employee->full_name] : null,
            'title' => $assignment->title,
            'description' => $assignment->description,
            'assigned_on' => $assignment->assigned_on->toDateString(),
            'due_on' => $assignment->due_on->toDateString(),
            'status' => $assignment->status,
        ];
    }
}
