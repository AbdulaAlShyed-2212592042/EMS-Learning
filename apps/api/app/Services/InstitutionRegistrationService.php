<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\Membership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\BuiltInRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class InstitutionRegistrationService
{
    public function register(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $user = User::query()->create([
                'public_id' => (string) Str::ulid(),
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'password' => $data['admin_password'],
            ]);

            $institution = Institution::query()->create([
                'public_id' => (string) Str::ulid(),
                'name' => $data['institution_name'],
                'slug' => 'institution-'.Str::lower((string) Str::ulid()),
                'institution_type' => $data['institution_type'],
                'status' => 'pending',
                'email' => $data['institution_email'] ?? null,
                'phone' => $data['institution_phone'] ?? null,
                'created_by' => $user->id,
            ]);

            $membership = Membership::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'user_id' => $user->id,
                'status' => 'active',
            ]);

            $adminRole = null;
            foreach (BuiltInRoles::institutionRoles() as $slug => $definition) {
                $role = $institution->roles()->create([
                    'name' => $definition['name'],
                    'slug' => $slug,
                    'is_system' => true,
                ]);
                $role->permissions()->sync(
                    Permission::query()->whereIn('slug', $definition['permissions'])->pluck('id'),
                );

                if ($slug === 'institution_admin') {
                    $adminRole = $role;
                }
            }

            if ($adminRole === null) {
                throw new LogicException('The built-in Institution Admin role is not configured.');
            }

            $membership->roles()->attach($adminRole->id, [
                'institution_id' => $institution->id,
            ]);

            return [$user, $institution, $membership];
        });
    }
}
