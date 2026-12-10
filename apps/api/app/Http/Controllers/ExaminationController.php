<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Services\ExaminationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ExaminationController
{
    public function index(Request $request, ExaminationService $service): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:160'],
            'academic_year' => ['nullable', 'string', 'size:26'],
            'exam_type' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', Rule::in(['draft', 'active', 'inactive', 'completed'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        return response()->json($service->exams($this->institution($request), $filters));
    }

    public function show(Request $request, string $examination, ExaminationService $service): JsonResponse
    {
        $exam = $service->findExam($this->institution($request), $examination);
        $exam->load(['academicYear', 'academicSession', 'subjects.subject', 'subjects.academicClass', 'subjects.section', 'schedules.examinationSubject.subject', 'schedules.academicClass', 'schedules.section']);
        return response()->json([
            'data' => [
                'id' => $exam->public_id,
                'name' => $exam->name,
                'exam_type' => $exam->exam_type,
                'starts_on' => $exam->starts_on->toDateString(),
                'ends_on' => $exam->ends_on->toDateString(),
                'status' => $exam->status,
                'instructions' => $exam->instructions,
                'academic_year' => ['id' => $exam->academicYear->public_id, 'name' => $exam->academicYear->name],
                'academic_session' => $exam->academicSession ? ['id' => $exam->academicSession->public_id, 'name' => $exam->academicSession->name] : null,
                'subjects' => $exam->subjects->map(static fn ($subject): array => [
                    'id' => $subject->public_id,
                    'subject' => ['id' => $subject->subject->public_id, 'name' => $subject->subject->name],
                    'class' => ['id' => $subject->academicClass->public_id, 'name' => $subject->academicClass->name],
                    'section' => $subject->section ? ['id' => $subject->section->public_id, 'name' => $subject->section->name] : null,
                    'full_marks' => (float) $subject->full_marks,
                    'pass_marks' => (float) $subject->pass_marks,
                    'theory_marks' => $subject->theory_marks !== null ? (float) $subject->theory_marks : null,
                    'practical_marks' => $subject->practical_marks !== null ? (float) $subject->practical_marks : null,
                    'internal_marks' => $subject->internal_marks !== null ? (float) $subject->internal_marks : null,
                    'is_compulsory' => $subject->is_compulsory,
                ])->values(),
                'schedules' => $exam->schedules->map(static fn ($schedule): array => [
                    'id' => $schedule->public_id,
                    'subject' => $schedule->examinationSubject->subject->name,
                    'class' => $schedule->academicClass->name,
                    'section' => $schedule->section?->name,
                    'exam_date' => $schedule->exam_date->toDateString(),
                    'starts_at' => $schedule->starts_at,
                    'ends_at' => $schedule->ends_at,
                    'venue' => $schedule->venue,
                    'instructions' => $schedule->instructions,
                    'status' => $schedule->status,
                ])->values(),
            ],
        ]);
    }

    public function store(Request $request, ExaminationService $service): JsonResponse
    {
        $data = $request->validate([
            'academic_year_public_id' => ['required', 'string', 'size:26'],
            'academic_session_public_id' => ['nullable', 'string', 'size:26'],
            'name' => ['required', 'string', 'max:160'],
            'exam_type' => ['required', 'string', 'max:40'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(['draft', 'active', 'inactive', 'completed'])],
            'instructions' => ['nullable', 'string', 'max:5000'],
        ]);
        $exam = $service->createExamination($this->institution($request), $request->user(), $data, $request);
        return response()->json(['data' => $this->summaryForExam($exam)], 201);
    }

    public function update(Request $request, string $examination, ExaminationService $service): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'exam_type' => ['sometimes', 'required', 'string', 'max:40'],
            'starts_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'inactive', 'completed'])],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
        if ($data === []) throw ValidationException::withMessages(['examination' => 'At least one field must be provided.']);
        $exam = $service->updateExamination($this->institution($request), $request->user(), $examination, $data, $request);
        return response()->json(['data' => $this->summaryForExam($exam)]);
    }

    public function configureSubject(Request $request, string $examination, ExaminationService $service): JsonResponse
    {
        $data = $request->validate([
            'academic_class_public_id' => ['required', 'string', 'size:26'],
            'academic_section_public_id' => ['nullable', 'string', 'size:26'],
            'subject_public_id' => ['required', 'string', 'size:26'],
            'full_marks' => ['required', 'numeric', 'gt:0'],
            'pass_marks' => ['required', 'numeric', 'gte:0'],
            'theory_marks' => ['nullable', 'numeric', 'gte:0'],
            'practical_marks' => ['nullable', 'numeric', 'gte:0'],
            'internal_marks' => ['nullable', 'numeric', 'gte:0'],
            'is_compulsory' => ['sometimes', 'boolean'],
        ]);
        $subject = $service->configureSubject($this->institution($request), $request->user(), $examination, $data, $request);
        return response()->json(['data' => [
            'id' => $subject->public_id,
            'subject' => ['id' => $subject->subject->public_id, 'name' => $subject->subject->name],
            'class' => ['id' => $subject->academicClass->public_id, 'name' => $subject->academicClass->name],
            'section' => $subject->section ? ['id' => $subject->section->public_id, 'name' => $subject->section->name] : null,
            'full_marks' => (float) $subject->full_marks,
            'pass_marks' => (float) $subject->pass_marks,
        ]], 201);
    }

    public function schedule(Request $request, string $examination, ExaminationService $service): JsonResponse
    {
        $data = $request->validate([
            'examination_subject_public_id' => ['required', 'string', 'size:26'],
            'exam_date' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'venue' => ['nullable', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['scheduled', 'completed', 'cancelled'])],
        ]);
        $schedule = $service->schedule($this->institution($request), $request->user(), $examination, $data, $request);
        return response()->json(['data' => [
            'id' => $schedule->public_id,
            'subject' => $schedule->examinationSubject->subject->name,
            'exam_date' => $schedule->exam_date->toDateString(),
            'starts_at' => $schedule->starts_at,
            'ends_at' => $schedule->ends_at,
            'venue' => $schedule->venue,
            'status' => $schedule->status,
        ]], 201);
    }

    public function marks(Request $request, string $examination, string $subject, ExaminationService $service): JsonResponse
    {
        $filters = $request->validate(['per_page' => ['nullable', 'integer', 'between:1,100']]);
        return response()->json(['data' => $service->eligibleMarks($this->institution($request), $request->user(), $examination, $subject, $filters)]);
    }

    public function markSheetPdf(Request $request, string $examination, string $subject, ExaminationService $service): Response
    {
        $institution = $this->institution($request);
        $sheet = $service->markSheet($institution, $request->user(), $examination, $subject);

        return Pdf::loadView('examinations.mark-sheet', [
            'institution' => $institution,
            'sheet' => $sheet,
            'generatedAt' => now(),
        ])
            ->setPaper('a4')
            ->setOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false])
            ->download('mark-sheet-'.$examination.'-'.$subject.'.pdf');
    }

    public function saveMarks(Request $request, string $examination, string $subject, ExaminationService $service): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.student_enrollment_public_id' => ['required', 'string', 'size:26'],
            'items.*.marks_obtained' => ['nullable', 'numeric'],
            'items.*.result_status' => ['required', Rule::in(['present', 'absent', 'exempt'])],
            'items.*.remarks' => ['nullable', 'string', 'max:1000'],
        ]);
        $saved = $service->saveMarks($this->institution($request), $request->user(), $examination, $subject, $data['items'], $request);
        return response()->json(['data' => $saved]);
    }

    public function submitMarks(Request $request, string $examination, string $subject, ExaminationService $service): JsonResponse
    {
        return response()->json(['data' => $service->submitMarks($this->institution($request), $request->user(), $examination, $subject, $request)]);
    }

    public function decideMarks(Request $request, string $examination, string $subject, ExaminationService $service): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        return response()->json(['data' => $service->decideMarks($this->institution($request), $request->user(), $examination, $subject, $data['decision'], $data['reason'] ?? null, $request)]);
    }

    public function grading(Request $request, ExaminationService $service): JsonResponse
    {
        return response()->json(['data' => $service->gradingSystems($this->institution($request))]);
    }

    public function storeGrading(Request $request, ExaminationService $service): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'pass_percentage' => ['sometimes', 'numeric', 'between:0,100'],
            'is_default' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'ranges' => ['required', 'array', 'min:1', 'max:50'],
            'ranges.*.min_percentage' => ['required', 'numeric', 'between:0,100'],
            'ranges.*.max_percentage' => ['required', 'numeric', 'between:0,100'],
            'ranges.*.letter_grade' => ['required', 'string', 'max:20'],
            'ranges.*.grade_point' => ['required', 'numeric', 'gte:0'],
            'ranges.*.is_pass' => ['sometimes', 'boolean'],
        ]);
        $system = $service->saveGradingSystem($this->institution($request), $request->user(), $data, $request);
        return response()->json(['data' => [
            'id' => $system->public_id,
            'name' => $system->name,
            'pass_percentage' => (float) $system->pass_percentage,
            'is_default' => $system->is_default,
        ]], 201);
    }

    public function calculate(Request $request, string $examination, ExaminationService $service): JsonResponse
    {
        return response()->json(['data' => $service->calculate($this->institution($request), $request->user(), $examination, $request)]);
    }

    public function preview(Request $request, string $examination, ExaminationService $service): JsonResponse
    {
        return response()->json($service->preview($this->institution($request), $examination));
    }

    public function publish(Request $request, string $examination, ExaminationService $service): JsonResponse
    {
        return response()->json(['data' => $service->publish($this->institution($request), $request->user(), $examination, $request)]);
    }

    public function revise(Request $request, string $examination, string $student, ExaminationService $service): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'subjects' => ['required', 'array', 'min:1', 'max:100'],
            'subjects.*.examination_subject_public_id' => ['required', 'string', 'size:26'],
            'subjects.*.marks_obtained' => ['nullable', 'numeric', 'gte:0'],
            'subjects.*.result_status' => ['nullable', Rule::in(['passed', 'failed', 'absent', 'exempt'])],
        ]);
        $result = $service->revise($this->institution($request), $request->user(), $examination, $student, $data, $request);
        return response()->json(['data' => ['id' => $result->public_id, 'result_status' => $result->result_status]]);
    }

    public function studentResults(Request $request, string $student, ExaminationService $service): JsonResponse
    {
        $context = [
            'student_user_id' => $request->user()->id,
        ];
        $studentId = $student;
        return response()->json(['data' => $service->studentPublishedResults($this->institution($request), $request->user(), $studentId, $context)]);
    }

    public function myStudentResults(Request $request, ExaminationService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->publishedResultsForUser($this->institution($request), $request->user()),
        ]);
    }

    public function report(Request $request, string $examination, ExaminationService $service): JsonResponse
    {
        return response()->json(['data' => $service->report($this->institution($request), $examination)]);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }

    private function summaryForExam($exam): array
    {
        return [
            'id' => $exam->public_id,
            'name' => $exam->name,
            'exam_type' => $exam->exam_type,
            'starts_on' => $exam->starts_on->toDateString(),
            'ends_on' => $exam->ends_on->toDateString(),
            'status' => $exam->status,
            'instructions' => $exam->instructions,
            'academic_year' => $exam->academicYear ? ['id' => $exam->academicYear->public_id, 'name' => $exam->academicYear->name] : null,
            'academic_session' => $exam->academicSession ? ['id' => $exam->academicSession->public_id, 'name' => $exam->academicSession->name] : null,
        ];
    }
}
