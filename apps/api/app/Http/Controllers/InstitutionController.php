<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateInstitutionRequest;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class InstitutionController
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->institutionSummary(
                $request->attributes->get('currentInstitution'),
            ),
        ]);
    }

    public function update(
        UpdateInstitutionRequest $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $request->attributes->get('currentInstitution');

        DB::transaction(function () use ($institution, $request, $auditLogger): void {
            $changes = $request->validated();
            $institution->fill($changes);
            $institution->save();
            $auditLogger->record(
                'institution.profile_updated',
                $request->user(),
                $institution,
                $institution,
                ['fields' => array_keys($changes)],
                $request,
            );
        });

        return response()->json(['data' => $this->institutionSummary($institution->refresh())]);
    }

    public function members(Request $request): JsonResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        $members = Membership::query()
            ->where('institution_id', $institution->id)
            ->with(['user:id,public_id,name,email', 'roles:id,slug,name'])
            ->orderBy('id')
            ->paginate(50);

        return response()->json([
            'data' => $members->getCollection()->map(static fn (Membership $membership): array => [
                'id' => $membership->public_id,
                'status' => $membership->status,
                'user' => [
                    'id' => $membership->user->public_id,
                    'name' => $membership->user->name,
                    'email' => $membership->user->email,
                ],
                'roles' => $membership->roles->pluck('slug')->values(),
            ])->values(),
            'meta' => [
                'current_page' => $members->currentPage(),
                'last_page' => $members->lastPage(),
                'per_page' => $members->perPage(),
                'total' => $members->total(),
            ],
        ]);
    }

    public function assignFinanceApprover(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);
        $institution = $request->attributes->get('currentInstitution');
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [Str::lower(trim($data['email']))])
            ->where('status', 'active')
            ->first();
        if ($user === null) {
            throw new NotFoundHttpException('An active EMS account with this email address was not found.');
        }

        $accountantRole = Role::query()
            ->where('institution_id', $institution->id)
            ->where('slug', 'accountant')
            ->where('is_system', true)
            ->firstOrFail();

        return DB::transaction(function () use ($institution, $user, $accountantRole, $request, $auditLogger): JsonResponse {
            $membership = Membership::query()
                ->where('institution_id', $institution->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();
            $created = false;
            if ($membership === null) {
                $membership = Membership::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'user_id' => $user->id,
                    'status' => 'active',
                ]);
                $created = true;
            } elseif ($membership->status !== 'active') {
                throw new ConflictHttpException('This institution membership is inactive and cannot be assigned finance access.');
            }

            if ($membership->roles()->where('slug', 'institution_admin')->exists()) {
                throw new ConflictHttpException('This account already has institution administrator access.');
            }

            $alreadyAssigned = $membership->roles()->whereKey($accountantRole->id)->exists();
            if (! $alreadyAssigned) {
                $membership->roles()->syncWithoutDetaching([
                    $accountantRole->id => ['institution_id' => $institution->id],
                ]);
                $auditLogger->record(
                    'institution.finance_approver.assigned',
                    $request->user(),
                    $institution,
                    $membership,
                    ['user_id' => $user->id, 'role' => 'accountant'],
                    $request,
                );
            }

            return response()->json([
                'data' => [
                    'id' => $membership->public_id,
                    'status' => $membership->status,
                    'user' => ['id' => $user->public_id, 'name' => $user->name, 'email' => $user->email],
                    'roles' => $membership->fresh()->roles()->pluck('slug')->values(),
                ],
            ], $created ? 201 : 200);
        });
    }

    private function institutionSummary(Institution $institution): array
    {
        return [
            'id' => $institution->public_id,
            'name' => $institution->name,
            'slug' => $institution->slug,
            'type' => $institution->institution_type,
            'status' => $institution->status,
            'email' => $institution->email,
            'phone' => $institution->phone,
            'address' => $institution->address,
        ];
    }
}
