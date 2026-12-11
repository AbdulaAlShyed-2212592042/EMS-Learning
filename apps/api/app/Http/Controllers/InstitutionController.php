<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateInstitutionRequest;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Membership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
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

    public function storeLogo(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        $data = $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $file = $data['logo'];
        $path = $file->store(
            'institutions/'.$institution->public_id.'/branding',
            'private',
        );
        $previousPath = $institution->logo_path;

        try {
            DB::transaction(function () use ($institution, $request, $auditLogger, $file, $path): void {
                $institution->forceFill([
                    'logo_path' => $path,
                    'logo_original_name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 255, ''),
                    'logo_mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'logo_byte_size' => $file->getSize(),
                ])->save();
                $auditLogger->record(
                    'institution.logo_uploaded',
                    $request->user(),
                    $institution,
                    $institution,
                    ['mime_type' => $institution->logo_mime_type, 'byte_size' => $institution->logo_byte_size],
                    $request,
                );
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($path);
            throw $exception;
        }

        if ($previousPath !== null) {
            Storage::disk('private')->delete($previousPath);
        }

        return response()->json([
            'data' => [
                'logo_available' => true,
                'logo_url' => '/api/v1/institution/logo',
                'original_name' => $institution->logo_original_name,
                'mime_type' => $institution->logo_mime_type,
                'byte_size' => $institution->logo_byte_size,
            ],
        ]);
    }

    public function logo(Request $request): BinaryFileResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        if ($institution->logo_path === null) {
            throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())
                ->setModel(Institution::class, [$institution->public_id]);
        }

        $response = response()->file(Storage::disk('private')->path($institution->logo_path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        return $response;
    }

    public function dashboard(Request $request): JsonResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        $today = today()->toDateString();

        $studentAttendance = DB::table('student_attendance_records')
            ->where('institution_id', $institution->id)
            ->where('attendance_date', $today)
            ->selectRaw("count(*) as total")
            ->selectRaw("count(*) filter (where status = 'present') as present")
            ->selectRaw("count(*) filter (where status = 'absent') as absent")
            ->selectRaw("count(*) filter (where status = 'late') as late")
            ->first();

        $employeeAttendance = DB::table('employee_attendance_records')
            ->where('institution_id', $institution->id)
            ->where('attendance_date', $today)
            ->selectRaw("count(*) as total")
            ->selectRaw("count(*) filter (where status = 'present') as present")
            ->selectRaw("count(*) filter (where status = 'absent') as absent")
            ->selectRaw("count(*) filter (where status = 'late') as late")
            ->first();

        $recentPayments = DB::table('fee_payments')
            ->where('institution_id', $institution->id)
            ->where('status', 'verified')
            ->orderByDesc('verified_at')
            ->limit(5)
            ->get(['public_id', 'payment_date', 'amount_minor', 'currency', 'method'])
            ->map(static fn ($payment): array => [
                'id' => $payment->public_id,
                'payment_date' => $payment->payment_date,
                'amount_minor' => (int) $payment->amount_minor,
                'currency' => $payment->currency,
                'method' => $payment->method,
            ])
            ->values();

        $outstandingMinor = (int) DB::table('fee_invoices')
            ->where('institution_id', $institution->id)
            ->whereIn('status', ['open', 'partial', 'overdue'])
            ->selectRaw('coalesce(sum(total_minor - settled_minor), 0) as balance')
            ->value('balance');

        $publishedResults = DB::table('student_examination_results')
            ->where('institution_id', $institution->id)
            ->where('result_status', 'published')
            ->whereNotNull('published_at')
            ->count();

        $importantNotices = DB::table('notices')
            ->where('institution_id', $institution->id)
            ->where('status', 'published')
            ->whereIn('priority', ['important', 'emergency'])
            ->where(function ($query) use ($today): void {
                $query->whereNull('expires_at')
                    ->orWhereDate('expires_at', '>=', $today);
            })
            ->count();

        return response()->json([
            'data' => [
                'institution' => $this->institutionSummary($institution),
                'counts' => [
                    'students' => (int) DB::table('students')->where('institution_id', $institution->id)->count(),
                    'employees' => (int) DB::table('employees')->where('institution_id', $institution->id)->count(),
                    'members' => (int) DB::table('memberships')->where('institution_id', $institution->id)->where('status', 'active')->count(),
                    'published_results' => $publishedResults,
                    'important_notices' => $importantNotices,
                ],
                'attendance_today' => [
                    'students' => [
                        'total' => (int) ($studentAttendance->total ?? 0),
                        'present' => (int) ($studentAttendance->present ?? 0),
                        'absent' => (int) ($studentAttendance->absent ?? 0),
                        'late' => (int) ($studentAttendance->late ?? 0),
                    ],
                    'employees' => [
                        'total' => (int) ($employeeAttendance->total ?? 0),
                        'present' => (int) ($employeeAttendance->present ?? 0),
                        'absent' => (int) ($employeeAttendance->absent ?? 0),
                        'late' => (int) ($employeeAttendance->late ?? 0),
                    ],
                ],
                'finance' => [
                    'outstanding_minor' => $outstandingMinor,
                    'currency' => 'BDT',
                    'recent_payments' => $recentPayments,
                ],
            ],
        ]);
    }

    public function settings(Request $request): JsonResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        $settings = InstitutionSetting::query()
            ->where('institution_id', $institution->id)
            ->first();
        if ($settings === null) {
            $settings = InstitutionSetting::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'locale' => 'en',
                'date_format' => 'd-m-Y',
                'timezone' => 'Asia/Dhaka',
                'currency' => 'BDT',
                'receipt_footer' => null,
                'id_card_theme' => 'emerald',
                'id_card_footer' => null,
                'id_card_layout' => 'landscape',
            ]);
        }
        return response()->json(['data' => $this->settingsSummary($settings)]);
    }

    public function updateSettings(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        $data = $request->validate([
            'locale' => ['required', 'in:en,bn'],
            'date_format' => ['required', 'in:d-m-Y,Y-m-d,m/d/Y'],
            'timezone' => ['required', 'timezone:all'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'id_card_theme' => ['sometimes', 'required', 'in:emerald,blue,maroon'],
            'id_card_footer' => ['sometimes', 'nullable', 'string', 'max:200'],
            'id_card_layout' => ['sometimes', 'required', 'in:landscape,portrait'],
        ]);
        $settings = DB::transaction(function () use ($institution, $request, $auditLogger, $data): InstitutionSetting {
            $settings = InstitutionSetting::query()
                ->where('institution_id', $institution->id)
                ->first();
            if ($settings === null) {
                $settings = InstitutionSetting::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'locale' => 'en',
                    'date_format' => 'd-m-Y',
                    'timezone' => 'Asia/Dhaka',
                    'currency' => 'BDT',
                    'id_card_theme' => 'emerald',
                    'id_card_footer' => null,
                    'id_card_layout' => 'landscape',
                ]);
            }
            $settings->fill([
                'locale' => $data['locale'],
                'date_format' => $data['date_format'],
                'timezone' => $data['timezone'],
                'currency' => 'BDT',
                'receipt_footer' => isset($data['receipt_footer']) ? trim($data['receipt_footer']) : null,
                'id_card_theme' => $data['id_card_theme'] ?? $settings->id_card_theme,
                'id_card_footer' => array_key_exists('id_card_footer', $data)
                    ? (isset($data['id_card_footer']) ? trim($data['id_card_footer']) : null)
                    : $settings->id_card_footer,
                'id_card_layout' => $data['id_card_layout'] ?? $settings->id_card_layout,
            ]);
            $settings->save();
            $auditLogger->record(
                'institution.settings_updated',
                $request->user(),
                $institution,
                $settings,
                ['fields' => array_keys($data)],
                $request,
            );
            return $settings;
        });
        return response()->json(['data' => $this->settingsSummary($settings)]);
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

    private function settingsSummary(InstitutionSetting $settings): array
    {
        return [
            'locale' => $settings->locale,
            'date_format' => $settings->date_format,
            'timezone' => $settings->timezone,
            'currency' => $settings->currency,
            'receipt_footer' => $settings->receipt_footer,
            'id_card_theme' => $settings->id_card_theme,
            'id_card_footer' => $settings->id_card_footer,
            'id_card_layout' => $settings->id_card_layout,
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
            'logo_available' => $institution->logo_path !== null,
            'logo_url' => $institution->logo_path !== null ? '/api/v1/institution/logo' : null,
        ];
    }
}
