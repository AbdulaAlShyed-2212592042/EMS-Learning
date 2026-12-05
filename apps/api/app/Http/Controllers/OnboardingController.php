<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OnboardingController
{
    public function status(Request $request): JsonResponse
    {
        $memberships = $request->user()
            ->memberships()
            ->with(['institution', 'roles'])
            ->orderBy('id')
            ->get()
            ->map(static fn ($membership): array => [
                'membership_id' => $membership->public_id,
                'membership_status' => $membership->status,
                'institution' => [
                    'id' => $membership->institution->public_id,
                    'name' => $membership->institution->name,
                    'type' => $membership->institution->institution_type,
                    'status' => $membership->institution->status,
                ],
                'roles' => $membership->roles->pluck('slug')->values(),
            ]);

        return response()->json(['data' => $memberships]);
    }
}
