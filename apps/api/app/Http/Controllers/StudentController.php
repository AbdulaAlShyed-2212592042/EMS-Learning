<?php

namespace App\Http\Controllers;

use App\Http\Requests\RejectStudentAdmissionRequest;
use App\Http\Requests\SearchStudentsRequest;
use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\TransferStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Http\Requests\WithdrawStudentRequest;
use App\Models\Institution;
use App\Models\Student;
use App\Services\StudentAdmissionService;
use App\Services\StudentQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class StudentController
{
    public function index(SearchStudentsRequest $request, StudentQuery $students): JsonResponse
    {
        $institution = $this->institution($request);
        $paginator = $students->build($institution, $request->validated())
            ->paginate((int) $request->validated('per_page', 25))
            ->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (Student $student): array => $this->summary($student))
                ->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(
        StoreStudentRequest $request,
        StudentAdmissionService $admissions,
    ): JsonResponse {
        $student = $admissions->admit(
            $this->institution($request),
            $request->user(),
            $request->validated(),
            $request,
        );

        return response()->json(['data' => $this->summary($student, true)], 201);
    }

    public function show(Request $request, string $student): JsonResponse
    {
        $record = $this->findStudent($request, $student)->load([
            'guardians',
            'enrollments.academicSession',
            'enrollments.academicClass',
            'enrollments.section',
            'enrollments.academicGroup',
            'enrollments.shift',
            'documents',
            'statusHistory',
        ]);

        return response()->json(['data' => $this->summary($record, true)]);
    }

    public function update(
        UpdateStudentRequest $request,
        string $student,
        StudentAdmissionService $admissions,
    ): JsonResponse {
        $record = $this->findStudent($request, $student);
        $updated = $admissions->updateProfile(
            $record,
            $this->institution($request),
            $request->user(),
            $request->validated(),
            $request,
        );

        return response()->json(['data' => $this->summary($updated, true)]);
    }

    public function approve(
        Request $request,
        string $student,
        StudentAdmissionService $admissions,
    ): JsonResponse {
        $record = $admissions->approve(
            $this->institution($request),
            $student,
            $request->user(),
            $request,
        );

        return response()->json(['data' => $this->summary($record, true)]);
    }

    public function reject(
        RejectStudentAdmissionRequest $request,
        string $student,
        StudentAdmissionService $admissions,
    ): JsonResponse {
        $record = $admissions->reject(
            $this->institution($request),
            $student,
            $request->user(),
            $request->validated('reason'),
            $request,
        );

        return response()->json(['data' => $this->summary($record, true)]);
    }

    public function transfer(
        TransferStudentRequest $request,
        string $student,
        StudentAdmissionService $admissions,
    ): JsonResponse {
        $record = $admissions->transfer(
            $this->institution($request),
            $student,
            $request->user(),
            $request->validated(),
            $request,
        );

        return response()->json(['data' => $this->summary($record, true)]);
    }

    public function withdraw(
        WithdrawStudentRequest $request,
        string $student,
        StudentAdmissionService $admissions,
    ): JsonResponse {
        $record = $admissions->withdraw(
            $this->institution($request),
            $student,
            $request->user(),
            $request->validated(),
            $request,
        );

        return response()->json(['data' => $this->summary($record, true)]);
    }

    public function findStudent(Request $request, string $publicId): Student
    {
        return Student::query()
            ->where('institution_id', $this->institution($request)->id)
            ->where('public_id', $publicId)
            ->firstOrFail();
    }

    private function summary(Student $student, bool $details = false): array
    {
        $enrollments = $student->relationLoaded('enrollments')
            ? $student->enrollments
            : collect();

        $data = [
            'id' => $student->public_id,
            'student_number' => $student->student_number,
            'full_name' => $student->full_name,
            'full_name_bn' => $student->full_name_bn,
            'gender' => $student->gender,
            'date_of_birth' => $student->date_of_birth->toDateString(),
            'birth_registration_number' => $student->birth_registration_number,
            'phone' => $student->phone,
            'email' => $student->email,
            'address' => $student->address,
            'status' => $student->status,
            'admitted_at' => $student->admitted_at?->toIso8601String(),
            'withdrawn_at' => $student->withdrawn_at?->toIso8601String(),
            'photo_available' => $student->photo_path !== null,
            'photo_url' => $student->photo_path === null ? null : '/api/v1/students/'.$student->public_id.'/photo',
            'guardians' => $student->relationLoaded('guardians')
                ? $student->guardians->map(static fn ($guardian): array => [
                    'id' => $guardian->public_id,
                    'full_name' => $guardian->full_name,
                    'relationship' => $guardian->pivot->relationship,
                    'is_primary' => (bool) $guardian->pivot->is_primary,
                    'phone' => $guardian->phone,
                    'email' => $guardian->email,
                    'occupation' => $guardian->occupation,
                    'address' => $guardian->address,
                ])->values()
                : [],
            'current_enrollment' => $enrollments
                ->first(static fn ($enrollment): bool => in_array($enrollment->status, ['active', 'pending'], true))
                ? $this->enrollmentSummary($enrollments->first(
                    static fn ($enrollment): bool => in_array($enrollment->status, ['active', 'pending'], true),
                ))
                : null,
        ];

        if ($details) {
            $data['enrollments'] = $enrollments
                ->map(fn ($enrollment): array => $this->enrollmentSummary($enrollment))
                ->values();
            $data['documents'] = $student->relationLoaded('documents')
                ? $student->documents->map(static fn ($document): array => [
                    'id' => $document->public_id,
                    'category' => $document->category,
                    'original_name' => $document->original_name,
                    'mime_type' => $document->mime_type,
                    'byte_size' => $document->byte_size,
                    'uploaded_at' => $document->created_at?->toIso8601String(),
                    'download_url' => '/api/v1/students/'.$student->public_id.'/documents/'
                        .$document->public_id.'/download',
                ])->values()
                : [];
            $data['status_history'] = $student->relationLoaded('statusHistory')
                ? $student->statusHistory->map(static fn ($history): array => [
                    'from' => $history->from_status,
                    'to' => $history->to_status,
                    'reason' => $history->reason,
                    'changed_at' => $history->occurred_at->toIso8601String(),
                ])->values()
                : [];
        }

        return $data;
    }

    private function enrollmentSummary($enrollment): array
    {
        return [
            'id' => $enrollment->public_id,
            'academic_session' => [
                'id' => $enrollment->academicSession->public_id,
                'name' => $enrollment->academicSession->name,
                'academic_year' => [
                    'id' => $enrollment->academicSession->academicYear->public_id,
                    'name' => $enrollment->academicSession->academicYear->name,
                ],
            ],
            'class' => [
                'id' => $enrollment->academicClass->public_id,
                'name' => $enrollment->academicClass->name,
            ],
            'section' => $enrollment->section === null
                ? null
                : ['id' => $enrollment->section->public_id, 'name' => $enrollment->section->name],
            'group' => $enrollment->academicGroup === null
                ? null
                : ['id' => $enrollment->academicGroup->public_id, 'name' => $enrollment->academicGroup->name],
            'shift' => $enrollment->shift === null
                ? null
                : ['id' => $enrollment->shift->public_id, 'name' => $enrollment->shift->name],
            'roll_number' => $enrollment->roll_number,
            'status' => $enrollment->status,
            'started_on' => $enrollment->started_on->toDateString(),
            'ended_on' => $enrollment->ended_on?->toDateString(),
            'change_reason' => $enrollment->change_reason,
        ];
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
