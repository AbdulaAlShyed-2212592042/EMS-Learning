<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudentProgressionReportRequest;
use App\Models\Institution;
use App\Models\StudentAcademicDecision;
use App\Models\StudentEnrollment;
use App\Models\StudentScholarship;
use App\Models\StudentStatusHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

final class StudentProgressionReportController
{
    public function __invoke(StudentProgressionReportRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $institution = $request->attributes->get('currentInstitution');

        return match ($filters['type']) {
            'promotions', 'repeated' => $this->decisions($institution, $filters),
            'transfers' => $this->transfers($institution, $filters),
            'withdrawals', 'readmissions' => $this->statusChanges($institution, $filters),
            'scholarships' => $this->scholarships($institution, $filters),
        };
    }

    private function decisions(Institution $institution, array $filters): JsonResponse
    {
        $query = StudentAcademicDecision::query()
            ->where('institution_id', $institution->id)
            ->where('decision', $filters['type'] === 'repeated' ? 'repeated' : 'promoted')
            ->with([
                'student',
                'sourceEnrollment.academicSession',
                'sourceEnrollment.academicClass',
                'targetEnrollment.academicSession',
                'targetEnrollment.academicClass',
            ]);
        if (isset($filters['academic_session_id'])) {
            $query->whereHas('targetEnrollment.academicSession', static fn (Builder $session) => $session
                ->where('public_id', $filters['academic_session_id']));
        }
        $this->searchStudent($query, $filters['q'] ?? null);
        $paginator = $query->orderByDesc('effective_on')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return $this->response($paginator, static fn (StudentAcademicDecision $decision): array => [
            'student_id' => $decision->student->public_id,
            'student_number' => $decision->student->student_number,
            'student_name' => $decision->student->full_name,
            'decision' => $decision->decision,
            'academic_result' => $decision->academic_result,
            'reason' => $decision->reason,
            'effective_on' => $decision->effective_on->toDateString(),
            'from_session' => $decision->sourceEnrollment->academicSession->name,
            'from_class' => $decision->sourceEnrollment->academicClass->name,
            'to_session' => $decision->targetEnrollment->academicSession->name,
            'to_class' => $decision->targetEnrollment->academicClass->name,
        ]);
    }

    private function transfers(Institution $institution, array $filters): JsonResponse
    {
        $query = StudentEnrollment::query()
            ->where('institution_id', $institution->id)
            ->where('status', 'transferred')
            ->with([
                'student.enrollments.academicSession',
                'student.enrollments.academicClass',
                'student.enrollments.section',
                'academicSession',
                'academicClass',
                'section',
            ]);
        if (isset($filters['academic_session_id'])) {
            $query->whereHas('academicSession', static fn (Builder $session) => $session
                ->where('public_id', $filters['academic_session_id']));
        }
        $this->searchStudent($query, $filters['q'] ?? null);
        $paginator = $query->orderByDesc('ended_on')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return $this->response($paginator, static function (StudentEnrollment $enrollment): array {
            $destination = $enrollment->student->enrollments
                ->filter(static fn (StudentEnrollment $candidate): bool => $enrollment->ended_on !== null
                    && $candidate->id !== $enrollment->id
                    && $candidate->started_on >= $enrollment->ended_on
                    && $candidate->change_reason === $enrollment->change_reason)
                ->sortBy('started_on')
                ->first();

            return [
                'student_id' => $enrollment->student->public_id,
                'student_number' => $enrollment->student->student_number,
                'student_name' => $enrollment->student->full_name,
                'from_session' => $enrollment->academicSession->name,
                'from_class' => $enrollment->academicClass->name,
                'from_section' => $enrollment->section?->name,
                'to_session' => $destination?->academicSession?->name,
                'to_class' => $destination?->academicClass?->name,
                'to_section' => $destination?->section?->name,
                'effective_on' => $enrollment->ended_on?->toDateString(),
                'reason' => $enrollment->change_reason,
            ];
        });
    }

    private function statusChanges(Institution $institution, array $filters): JsonResponse
    {
        $isReadmission = $filters['type'] === 'readmissions';
        $query = StudentStatusHistory::query()
            ->where('institution_id', $institution->id)
            ->where('to_status', $isReadmission ? 'admitted' : 'withdrawn')
            ->when($isReadmission, static fn (Builder $history) => $history->where('from_status', 'withdrawn'))
            ->with('student');
        $this->searchStudent($query, $filters['q'] ?? null);
        $paginator = $query->orderByDesc('occurred_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return $this->response($paginator, static fn (StudentStatusHistory $history): array => [
            'student_id' => $history->student->public_id,
            'student_number' => $history->student->student_number,
            'student_name' => $history->student->full_name,
            'status' => $history->to_status,
            'occurred_at' => $history->occurred_at->toIso8601String(),
            'reason' => $history->reason,
        ]);
    }

    private function scholarships(Institution $institution, array $filters): JsonResponse
    {
        $query = StudentScholarship::query()
            ->where('institution_id', $institution->id)
            ->with(['student', 'academicSession']);
        if (isset($filters['academic_session_id'])) {
            $query->whereHas('academicSession', static fn (Builder $session) => $session
                ->where('public_id', $filters['academic_session_id']));
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        $this->searchStudent($query, $filters['q'] ?? null);
        $paginator = $query->orderByDesc('effective_from')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return $this->response($paginator, static fn (StudentScholarship $scholarship): array => [
            'student_id' => $scholarship->student->public_id,
            'student_number' => $scholarship->student->student_number,
            'student_name' => $scholarship->student->full_name,
            'name' => $scholarship->name,
            'type' => $scholarship->type,
            'amount_minor' => $scholarship->amount_minor,
            'percentage' => $scholarship->percentage,
            'currency' => $scholarship->currency,
            'academic_session' => $scholarship->academicSession->name,
            'status' => $scholarship->status,
            'effective_from' => $scholarship->effective_from->toDateString(),
            'expires_on' => $scholarship->expires_on?->toDateString(),
        ]);
    }

    private function searchStudent(Builder $query, ?string $search): void
    {
        if ($search === null || trim($search) === '') {
            return;
        }
        $term = '%'.Str::lower(trim($search)).'%';
        $query->whereHas('student', static fn (Builder $student) => $student
            ->whereRaw('LOWER(full_name) LIKE ?', [$term])
            ->orWhereRaw('LOWER(student_number) LIKE ?', [$term]));
    }

    private function response($paginator, callable $map): JsonResponse
    {
        return response()->json([
            'data' => $paginator->getCollection()->map($map)->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
