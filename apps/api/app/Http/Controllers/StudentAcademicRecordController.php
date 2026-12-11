<?php

namespace App\Http\Controllers;

use App\Http\Requests\DecideStudentScholarshipRequest;
use App\Http\Requests\StorePreviousSchoolRecordRequest;
use App\Http\Requests\StoreStudentScholarshipRequest;
use App\Models\AcademicSession;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentPreviousSchoolRecord;
use App\Models\StudentScholarship;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class StudentAcademicRecordController
{
    public function history(Request $request, string $student): JsonResponse
    {
        $record = $this->findStudent($request, $student)->load([
            'enrollments.academicSession.academicYear',
            'enrollments.academicClass',
            'enrollments.section',
            'enrollments.academicGroup',
            'enrollments.shift',
            'academicDecisions.sourceEnrollment.academicSession',
            'academicDecisions.sourceEnrollment.academicClass',
            'academicDecisions.targetEnrollment.academicSession',
            'academicDecisions.targetEnrollment.academicClass',
            'academicDecisions.targetEnrollment.section',
            'academicDecisions.failedSubjects',
            'previousSchoolRecords.document',
            'previousSchoolRecords.student',
            'scholarships.academicSession',
            'statusHistory',
        ]);

        return response()->json([
            'data' => [
                'student' => [
                    'id' => $record->public_id,
                    'student_number' => $record->student_number,
                    'full_name' => $record->full_name,
                    'status' => $record->status,
                ],
                'enrollments' => $record->enrollments->map(static fn ($enrollment): array => [
                    'id' => $enrollment->public_id,
                    'academic_session' => $enrollment->academicSession->name,
                    'academic_year' => $enrollment->academicSession->academicYear->name,
                    'class' => $enrollment->academicClass->name,
                    'section' => $enrollment->section?->name,
                    'roll_number' => $enrollment->roll_number,
                    'status' => $enrollment->status,
                    'started_on' => $enrollment->started_on->toDateString(),
                    'ended_on' => $enrollment->ended_on?->toDateString(),
                    'reason' => $enrollment->change_reason,
                ])->values(),
                'decisions' => $record->academicDecisions->map(static fn ($decision): array => [
                    'id' => $decision->public_id,
                    'decision' => $decision->decision,
                    'academic_result' => $decision->academic_result,
                    'reason' => $decision->reason,
                    'effective_on' => $decision->effective_on->toDateString(),
                    'from' => [
                        'session' => $decision->sourceEnrollment->academicSession->name,
                        'class' => $decision->sourceEnrollment->academicClass->name,
                    ],
                    'to' => [
                        'session' => $decision->targetEnrollment->academicSession->name,
                        'class' => $decision->targetEnrollment->academicClass->name,
                        'section' => $decision->targetEnrollment->section?->name,
                    ],
                    'failed_subjects' => $decision->failedSubjects->map(static fn ($failed): array => [
                        'subject_name' => $failed->subject_name,
                        'assessment_name' => $failed->assessment_name,
                        'marks_obtained' => $failed->marks_obtained,
                        'marks_total' => $failed->marks_total,
                    ])->values(),
                ])->values(),
                'previous_schools' => $record->previousSchoolRecords
                    ->map(fn (StudentPreviousSchoolRecord $school): array => $this->previousSchoolSummary($school))
                    ->values(),
                'scholarships' => $record->scholarships
                    ->map(fn (StudentScholarship $scholarship): array => $this->scholarshipSummary($scholarship))
                    ->values(),
                'status_history' => $record->statusHistory->map(static fn ($history): array => [
                    'from' => $history->from_status,
                    'to' => $history->to_status,
                    'reason' => $history->reason,
                    'changed_at' => $history->occurred_at->toIso8601String(),
                ])->values(),
            ],
        ]);
    }

    public function previousSchools(Request $request, string $student): JsonResponse
    {
        $record = $this->findStudent($request, $student);
        $schools = StudentPreviousSchoolRecord::query()
            ->where('institution_id', $record->institution_id)
            ->where('student_id', $record->id)
            ->with(['document', 'student'])
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        return response()->json([
            'data' => $schools->getCollection()
                ->map(fn (StudentPreviousSchoolRecord $school): array => $this->previousSchoolSummary($school))
                ->values(),
            'meta' => [
                'current_page' => $schools->currentPage(),
                'last_page' => $schools->lastPage(),
                'per_page' => $schools->perPage(),
                'total' => $schools->total(),
            ],
        ]);
    }

    public function storePreviousSchool(
        StorePreviousSchoolRecordRequest $request,
        string $student,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $record = $this->findStudent($request, $student);
        $document = null;
        if ($request->validated('document_id') !== null) {
            $document = StudentDocument::query()
                ->where('institution_id', $record->institution_id)
                ->where('student_id', $record->id)
                ->where('public_id', $request->validated('document_id'))
                ->first();
            if ($document === null) {
                throw ValidationException::withMessages([
                    'document_id' => ['Select a private document uploaded for this student.'],
                ]);
            }
        }

        $school = DB::transaction(function () use ($request, $record, $document, $auditLogger): StudentPreviousSchoolRecord {
            $school = StudentPreviousSchoolRecord::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $record->institution_id,
                'student_id' => $record->id,
                'institution_name' => $request->validated('institution_name'),
                'class_name' => $request->validated('class_name'),
                'academic_year' => $request->validated('academic_year'),
                'examination_name' => $request->validated('examination_name'),
                'result' => $request->validated('result'),
                'notes' => $request->validated('notes'),
                'document_id' => $document?->id,
                'recorded_by' => $request->user()->id,
            ]);
            $auditLogger->record(
                'student.previous_school_recorded',
                $request->user(),
                $this->institution($request),
                $school,
                ['student_id' => $record->public_id, 'document_id' => $document?->public_id],
                $request,
            );

            return $school->load(['document', 'student']);
        });

        return response()->json(['data' => $this->previousSchoolSummary($school)], 201);
    }

    public function scholarships(Request $request, string $student): JsonResponse
    {
        $record = $this->findStudent($request, $student);
        $scholarships = StudentScholarship::query()
            ->where('institution_id', $record->institution_id)
            ->where('student_id', $record->id)
            ->with('academicSession')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return response()->json([
            'data' => $scholarships->getCollection()
                ->map(fn (StudentScholarship $scholarship): array => $this->scholarshipSummary($scholarship))
                ->values(),
            'meta' => [
                'current_page' => $scholarships->currentPage(),
                'last_page' => $scholarships->lastPage(),
                'per_page' => $scholarships->perPage(),
                'total' => $scholarships->total(),
            ],
        ]);
    }

    public function storeScholarship(
        StoreStudentScholarshipRequest $request,
        string $student,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $record = $this->findStudent($request, $student);
        $data = $request->validated();
        $session = AcademicSession::query()
            ->where('institution_id', $record->institution_id)
            ->where('public_id', $data['academic_session_id'])
            ->with('academicYear')
            ->firstOrFail();
        if (in_array($session->status, ['closed', 'inactive'], true)
            || in_array($session->academicYear->status, ['closed', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'academic_session_id' => ['Select an open academic session.'],
            ]);
        }
        if ($data['effective_from'] < $session->starts_on->toDateString()
            || $data['effective_from'] > $session->ends_on->toDateString()
            || (isset($data['expires_on']) && $data['expires_on'] > $session->ends_on->toDateString())) {
            throw ValidationException::withMessages([
                'effective_from' => ['Scholarship dates must fall within the selected academic session.'],
            ]);
        }

        $scholarship = DB::transaction(function () use (
            $request,
            $record,
            $session,
            $data,
            $auditLogger,
        ): StudentScholarship {
            $scholarship = StudentScholarship::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $record->institution_id,
                'student_id' => $record->id,
                'academic_session_id' => $session->id,
                'name' => $data['name'],
                'type' => $data['type'],
                'amount_minor' => $data['amount_minor'] ?? null,
                'percentage' => $data['percentage'] ?? null,
                'currency' => $data['currency'] ?? 'BDT',
                'effective_from' => $data['effective_from'],
                'expires_on' => $data['expires_on'] ?? null,
                'status' => 'pending',
                'reason' => $data['reason'],
                'created_by' => $request->user()->id,
            ]);
            $auditLogger->record(
                'student.scholarship_created',
                $request->user(),
                $this->institution($request),
                $scholarship,
                ['student_id' => $record->public_id, 'status' => 'pending'],
                $request,
            );

            return $scholarship->load('academicSession');
        });

        return response()->json(['data' => $this->scholarshipSummary($scholarship)], 201);
    }

    public function approveScholarship(
        DecideStudentScholarshipRequest $request,
        string $student,
        string $scholarship,
        AuditLogger $auditLogger,
    ): JsonResponse {
        return $this->decideScholarship($request, $student, $scholarship, 'approved', $auditLogger);
    }

    public function rejectScholarship(
        DecideStudentScholarshipRequest $request,
        string $student,
        string $scholarship,
        AuditLogger $auditLogger,
    ): JsonResponse {
        return $this->decideScholarship($request, $student, $scholarship, 'rejected', $auditLogger);
    }

    public function idCard(Request $request, string $student): JsonResponse
    {
        $record = $this->findStudent($request, $student)->load([
            'guardians' => static fn ($query) => $query->wherePivot('is_primary', true),
            'enrollments' => static fn ($query) => $query
                ->where('status', 'active')
                ->with(['academicSession', 'academicClass', 'section']),
        ]);
        $enrollment = $record->enrollments->first();
        $institution = $this->institution($request);
        $institutionSettings = InstitutionSetting::query()
            ->where('institution_id', $institution->id)
            ->first();
        $guardian = $record->guardians->first();

        return response()->json([
            'data' => [
                'student' => [
                    'id' => $record->public_id,
                    'student_number' => $record->student_number,
                    'full_name' => $record->full_name,
                    'full_name_bn' => $record->full_name_bn,
                    'photo_url' => $record->photo_path === null
                        ? null
                        : '/api/v1/students/'.$record->public_id.'/photo',
                    'phone' => $record->phone,
                    'primary_contact_name' => $guardian?->full_name,
                    'primary_contact_phone' => $guardian?->phone,
                ],
                'institution' => [
                    'name' => $institution->name,
                    'type' => $institution->institution_type,
                    'phone' => $institution->phone,
                    'address' => $institution->address,
                    'logo_available' => $institution->logo_path !== null,
                    'logo_url' => $institution->logo_path !== null ? '/api/v1/institution/logo' : null,
                    'id_card_theme' => $institutionSettings?->id_card_theme ?? 'emerald',
                    'id_card_footer' => $institutionSettings?->id_card_footer,
                    'id_card_layout' => $institutionSettings?->id_card_layout ?? 'landscape',
                ],
                'class' => $enrollment?->academicClass->name,
                'section' => $enrollment?->section?->name,
                'academic_session' => $enrollment?->academicSession->name,
            ],
        ]);
    }

    private function decideScholarship(
        DecideStudentScholarshipRequest $request,
        string $student,
        string $publicId,
        string $status,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $record = $this->findStudent($request, $student);
        $scholarship = DB::transaction(function () use (
            $request,
            $record,
            $publicId,
            $status,
            $auditLogger,
        ): StudentScholarship {
            $scholarship = StudentScholarship::query()
                ->where('institution_id', $record->institution_id)
                ->where('student_id', $record->id)
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($scholarship->status !== 'pending') {
                throw new ConflictHttpException('Only pending scholarships can be approved or rejected.');
            }

            $scholarship->forceFill([
                'status' => $status,
                'decision_reason' => $request->validated('reason'),
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ])->save();
            $auditLogger->record(
                'student.scholarship_'.$status,
                $request->user(),
                $this->institution($request),
                $scholarship,
                ['student_id' => $record->public_id, 'reason' => $request->validated('reason')],
                $request,
            );

            return $scholarship->load('academicSession');
        });

        return response()->json(['data' => $this->scholarshipSummary($scholarship)]);
    }

    private function previousSchoolSummary(StudentPreviousSchoolRecord $school): array
    {
        return [
            'id' => $school->public_id,
            'institution_name' => $school->institution_name,
            'class_name' => $school->class_name,
            'academic_year' => $school->academic_year,
            'examination_name' => $school->examination_name,
            'result' => $school->result,
            'notes' => $school->notes,
            'document' => $school->document === null ? null : [
                'id' => $school->document->public_id,
                'name' => $school->document->original_name,
                'download_url' => '/api/v1/students/'.$school->student->public_id.'/documents/'
                    .$school->document->public_id.'/download',
            ],
            'recorded_at' => $school->created_at?->toIso8601String(),
        ];
    }

    private function scholarshipSummary(StudentScholarship $scholarship): array
    {
        return [
            'id' => $scholarship->public_id,
            'name' => $scholarship->name,
            'type' => $scholarship->type,
            'amount_minor' => $scholarship->amount_minor,
            'percentage' => $scholarship->percentage,
            'currency' => $scholarship->currency,
            'academic_session' => [
                'id' => $scholarship->academicSession->public_id,
                'name' => $scholarship->academicSession->name,
            ],
            'effective_from' => $scholarship->effective_from->toDateString(),
            'expires_on' => $scholarship->expires_on?->toDateString(),
            'status' => $scholarship->status,
            'reason' => $scholarship->reason,
            'decision_reason' => $scholarship->decision_reason,
            'decided_at' => $scholarship->decided_at?->toIso8601String(),
        ];
    }

    private function findStudent(Request $request, string $publicId): Student
    {
        return Student::query()
            ->where('institution_id', $this->institution($request)->id)
            ->where('public_id', $publicId)
            ->firstOrFail();
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
