<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkPromoteStudentsRequest;
use App\Http\Requests\PromoteStudentRequest;
use App\Http\Requests\ReadmitStudentRequest;
use App\Models\Institution;
use App\Services\StudentProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StudentProgressionController
{
    public function promote(
        PromoteStudentRequest $request,
        string $student,
        StudentProgressionService $progression,
    ): JsonResponse {
        return response()->json([
            'data' => $progression->decide(
                $this->institution($request),
                $request->user(),
                $student,
                $request->validated(),
                $request,
            ),
        ], 201);
    }

    public function bulkPromote(
        BulkPromoteStudentsRequest $request,
        StudentProgressionService $progression,
    ): JsonResponse {
        $decisions = $progression->decideMany(
            $this->institution($request),
            $request->user(),
            $request->validated('items'),
            $request,
        );

        return response()->json([
            'data' => $decisions,
            'meta' => ['processed' => count($decisions)],
        ], 201);
    }

    public function readmit(
        ReadmitStudentRequest $request,
        string $student,
        StudentProgressionService $progression,
    ): JsonResponse {
        $record = $progression->readmit(
            $this->institution($request),
            $request->user(),
            $student,
            $request->validated(),
            $request,
        );

        return response()->json([
            'data' => [
                'id' => $record->public_id,
                'student_number' => $record->student_number,
                'full_name' => $record->full_name,
                'status' => $record->status,
                'withdrawn_at' => $record->withdrawn_at?->toIso8601String(),
                'status_history' => $record->statusHistory->map(static fn ($history): array => [
                    'from' => $history->from_status,
                    'to' => $history->to_status,
                    'reason' => $history->reason,
                    'changed_at' => $history->occurred_at->toIso8601String(),
                ])->values(),
            ],
        ]);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
