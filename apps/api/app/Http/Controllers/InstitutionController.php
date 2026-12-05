<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateInstitutionRequest;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Permission;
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
            'data' => $this->institutionSummary($request->attributes->get('currentInstitution')),
        ]);
    }

    public function update(UpdateInstitutionRequest $request, AuditLogger $auditLogger): JsonResponse
    {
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
            ->with(['user:id,public_id,name,email', 'roles:id,public_id,slug,name'])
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
                'roles' => $membership->roles->map(static fn (Role $role): array => [
                    'id' => $role->public_id,
                    'slug' => $role->slug,
                    'name' => $role->name,
                ])->values(),
            ])->values(),
            'meta' => [
                'current_page' => $members->currentPage(),
                'last_page' => $members->lastPage(),
                'per_page' => $members->perPage(),
                'total' => $members->total(),
            ],
        ]);
    }

    public function permissions(Request $request): JsonResponse
    {
        $permissions = Permission::query()
            ->where('slug', 'not like', 'platform.%')
            ->orderBy('name')
            ->get()
            ->map(static fn (Permission $permission): array => [
                'id' => $permission->id,
                'slug' => $permission->slug,
                'name' => $permission->name,
                'description' => $permission->description,
            ])
            ->values();
        return response()->json(['data' => $permissions]);
    }

    public function roles(Request $request): JsonResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        $roles = Role::query()
            ->where('institution_id', $institution->id)
            ->with(['permissions:id,slug,name'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): array => $this->roleSummary($role))
            ->values();
        return response()->json(['data' => $roles]);
    }

    public function storeRole(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'permissions' => ['required', 'array', 'max:100'],
            'permissions.*' => ['required', 'integer', 'distinct'],
        ]);

        $permissionIds = Permission::query()
            ->whereIn('id', $data['permissions'])
            ->where('slug', 'not like', 'platform.%')
            ->pluck('id')
            ->all();
        if (count($permissionIds) !== count(array_unique($data['permissions']))) {
            throw new ConflictHttpException('One or more selected permissions are unavailable.');
        }

        $baseSlug = Str::slug($data['name']);
        $slug = $baseSlug;
        $suffix = 2;
        while (Role::query()->where('institution_id', $institution->id)->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix;
            $suffix++;
        }

        return DB::transaction(function () use ($institution, $request, $auditLogger, $permissionIds, $slug, $data): JsonResponse {
            $role = Role::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'name' => trim($data['name']),
                'slug' => $slug,
                'is_system' => false,
                'created_by' => $request->user()->id,
            ]);
            $role->permissions()->sync($permissionIds);
            $auditLogger->record(
                'institution.role_created',
                $request->user(),
                $institution,
                $role,
                ['name' => $role->name, 'permissions' => $permissionIds],
                $request,
            );
            return response()->json(['data' => $this->roleSummary($role->load('permissions'))], 201);
        });
    }

    public function updateRole(
        string $rolePublicId,
        Request $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $request->attributes->get('currentInstitution');
        $role = Role::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $rolePublicId)
            ->with('permissions')
            ->first();
        if ($role === null) {
            throw new NotFoundHttpException('Role not found.');
        }
        if ($role->is_system) {
            throw new ConflictHttpException('Built-in roles cannot be modified.');
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'permissions' => ['sometimes', 'required', 'array', 'max:100'],
            'permissions.*' => ['required', 'integer', 'distinct'],
        ]);
        if ($data === []) {
            throw new ConflictHttpException('At least one role field must be provided.');
        }

        return DB::transaction(function () use ($institution, $role, $data, $request, $auditLogger): JsonResponse {
            if (isset($data['name'])) {
                $role->name = trim($data['name']);
                $role->save();
            }
            if (isset($data['permissions'])) {
                $permissionIds = Permission::query()
                    ->whereIn('id', $data['permissions'])
                    ->where('slug', 'not like', 'platform.%')
                    ->pluck('id')
                    ->all();
                if (count($permissionIds) !== count(array_unique($data['permissions']))) {
                    throw new ConflictHttpException('One or more selected permissions are unavailable.');
                }
                $role->permissions()->sync($permissionIds);
            }
            $role->load('permissions');
            $auditLogger->record(
                'institution.role_updated',
                $request->user(),
                $institution,
                $role,
                ['name' => $role->name, 'permission_ids' => $role->permissions->pluck('id')->all()],
                $request,
            );
            return response()->json(['data' => $this->roleSummary($role)]);
        });
    }

    public function deleteRole(
        string $rolePublicId,
        Request $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $request->attributes->get('currentInstitution');
        $role = Role::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $rolePublicId)
            ->first();
        if ($role === null) {
            throw new NotFoundHttpException('Role not found.');
        }
        if ($role->is_system) {
            throw new ConflictHttpException('Built-in roles cannot be deleted.');
        }
        if ($role->memberships()->exists()) {
            throw new ConflictHttpException('Role cannot be deleted while it is assigned to members.');
        }

        DB::transaction(function () use ($institution, $role, $request, $auditLogger): void {
            $summary = $this->roleSummary($role);
            $role->permissions()->detach();
            $role->delete();
            $auditLogger->record(
                'institution.role_deleted',
                $request->user(),
                $institution,
                $role,
                $summary,
                $request,
            );
        });
        return response()->json(['data' => null], 200);
    }

    public function assignRole(
        string $membershipPublicId,
        Request $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $request->attributes->get('currentInstitution');
        $data = $request->validate([
            'role_public_id' => ['required', 'string', 'size:26'],
        ]);
        $membership = Membership::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $membershipPublicId)
            ->with(['user', 'roles'])
            ->first();
        if ($membership === null) {
            throw new NotFoundHttpException('Membership not found.');
        }
        $role = Role::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $data['role_public_id'])
            ->first();
        if ($role === null) {
            throw new NotFoundHttpException('Role not found.');
        }

        DB::transaction(function () use ($institution, $membership, $role, $request, $auditLogger): void {
            $membership->roles()->syncWithoutDetaching([
                $role->id => ['institution_id' => $institution->id],
            ]);
            $auditLogger->record(
                'institution.member_role_assigned',
                $request->user(),
                $institution,
                $membership,
                ['role_id' => $role->public_id, 'role' => $role->name, 'user_id' => $membership->user->public_id],
                $request,
            );
        });
        return response()->json([
            'data' => [
                'id' => $membership->public_id,
                'roles' => $membership->fresh()->roles()->pluck('slug')->values(),
            ],
        ]);
    }

    public function assignFinanceApprover(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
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
            if (! $membership->roles()->whereKey($accountantRole->id)->exists()) {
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

    private function roleSummary(Role $role): array
    {
        return [
            'id' => $role->public_id,
            'name' => $role->name,
            'slug' => $role->slug,
            'is_system' => $role->is_system,
            'permissions' => $role->relationLoaded('permissions')
                ? $role->permissions->map(static fn (Permission $permission): array => [
                    'id' => $permission->id,
                    'slug' => $permission->slug,
                    'name' => $permission->name,
                ])->values()
                : [],
        ];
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
