<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class AuthController
{
    public function login(LoginRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $data = $request->validated();
        $user = User::query()->where('email', $data['email'])->first();
        $valid = $user !== null
            && $user->status === 'active'
            && Hash::check($data['password'], $user->password);

        LoginHistory::query()->create([
            'user_id' => $user?->id,
            'login_identifier' => $data['email'],
            'succeeded' => $valid,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit($request->userAgent() ?? '', 1000, ''),
        ]);

        if (! $valid) {
            return response()->json(['message' => 'The supplied credentials are invalid.'], 401);
        }

        return DB::transaction(function () use ($data, $user, $request, $auditLogger): JsonResponse {
            $deviceName = $data['device_name'] ?? 'ems-client';
            $token = $user->createToken(
                $deviceName,
                ['*'],
                now()->addMinutes(config('sanctum.expiration')),
            );

            $auditLogger->record(
                'auth.login',
                $user,
                null,
                $user,
                ['device_name' => $deviceName],
                $request,
            );

            return response()->json([
                'data' => [
                    'access_token' => $token->plainTextToken,
                    'token_type' => 'Bearer',
                    'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
                    'user' => $this->userSummary($user),
                ],
            ]);
        });
    }

    public function logout(Request $request, AuditLogger $auditLogger): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        DB::transaction(function () use ($token, $user, $request, $auditLogger): void {
            if ($token instanceof PersonalAccessToken) {
                $auditLogger->record('auth.logout', $user, null, $user, [], $request);
                $token->delete();
            }
        });

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->userSummary($request->user()->load([
                'memberships.institution',
                'memberships.roles',
            ])),
        ]);
    }

    private function userSummary(User $user): array
    {
        return [
            'id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'memberships' => $user->relationLoaded('memberships')
                ? $user->memberships->map(static fn ($membership): array => [
                    'id' => $membership->public_id,
                    'status' => $membership->status,
                    'institution' => [
                        'id' => $membership->institution->public_id,
                        'name' => $membership->institution->name,
                        'status' => $membership->institution->status,
                    ],
                    'roles' => $membership->roles->pluck('slug')->values(),
                ])->values()
                : [],
        ];
    }
}
