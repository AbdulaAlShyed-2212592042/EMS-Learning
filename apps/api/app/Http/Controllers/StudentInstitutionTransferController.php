<?php

namespace App\Http\Controllers;

use App\Http\Requests\DecideStudentInstitutionTransferRequest;
use App\Http\Requests\StoreStudentInstitutionTransferRequest;
use App\Models\Institution;
use App\Services\StudentAdmissionService;
use App\Services\StudentInstitutionTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StudentInstitutionTransferController
{
    public function index(Request $request, StudentInstitutionTransferService $transfers): JsonResponse
    {
        return response()->json($transfers->list($this->institution($request)));
    }

    public function store(
        StoreStudentInstitutionTransferRequest $request,
        string $student,
        StudentInstitutionTransferService $transfers,
    ): JsonResponse {
        $transfer = $transfers->create(
            $this->institution($request),
            $request->user(),
            $student,
            $request->validated(),
            $request,
        );

        return response()->json([
            'data' => [
                'id' => $transfer->public_id,
                'status' => $transfer->status,
                'source_institution' => $transfer->sourceInstitution->name,
                'destination_institution' => $transfer->destinationInstitution->name,
                'consentor_name' => $transfer->consentor_name,
                'consented_at' => $transfer->consented_at->toDateString(),
                'request_reason' => $transfer->request_reason,
                'snapshot' => $transfer->snapshot,
            ],
        ], 201);
    }

    public function sourceApprove(
        Request $request,
        string $transfer,
        StudentInstitutionTransferService $transfers,
    ): JsonResponse {
        $result = $transfers->sourceApprove(
            $this->institution($request),
            $request->user(),
            $transfer,
            $request,
        );

        return response()->json(['data' => ['id' => $result->public_id, 'status' => $result->status]]);
    }

    public function decide(
        DecideStudentInstitutionTransferRequest $request,
        string $transfer,
        StudentInstitutionTransferService $transfers,
        StudentAdmissionService $admissions,
    ): JsonResponse {
        $result = $transfers->decide(
            $this->institution($request),
            $request->user(),
            $transfer,
            $request->validated(),
            $request,
            $admissions,
        );

        return response()->json([
            'data' => [
                'id' => $result->public_id,
                'status' => $result->status,
                'destination_student_id' => $result->destinationStudent?->public_id,
            ],
        ]);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
