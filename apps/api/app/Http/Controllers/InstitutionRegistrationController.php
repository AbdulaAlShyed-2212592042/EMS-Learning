<?php

namespace App\Http\Controllers;

use App\Http\Requests\InstitutionRegistrationRequest;
use App\Services\AuditLogger;
use App\Services\InstitutionRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class InstitutionRegistrationController
{
    public function store(
        InstitutionRegistrationRequest $request,
        InstitutionRegistrationService $registration,
        AuditLogger $auditLogger,
    ): JsonResponse {
        [$user, $institution] = DB::transaction(function () use ($request, $registration, $auditLogger): array {
            [$user, $institution] = $registration->register($request->validated());
            $auditLogger->record(
                'institution.registration_submitted',
                $user,
                $institution,
                $institution,
                ['institution_type' => $institution->institution_type],
                $request,
            );

            return [$user, $institution];
        });

        return response()->json([
            'data' => [
                'user' => [
                    'id' => $user->public_id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'institution' => [
                    'id' => $institution->public_id,
                    'name' => $institution->name,
                    'type' => $institution->institution_type,
                    'status' => $institution->status,
                ],
                'message' => 'Registration submitted for platform review. Sign in to check onboarding status.',
            ],
        ], 201);
    }
}
