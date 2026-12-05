<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Institution;
use App\Models\Role;
use App\Support\BuiltInRoles;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $permissionIds = [];
        foreach (BuiltInRoles::permissions() as $slug => [$name, $description]) {
            $permission = Permission::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description],
            );
            $permissionIds[$slug] = $permission->id;
        }

        foreach (BuiltInRoles::platformRoles() as $slug => $definition) {
            $role = Role::query()->updateOrCreate(
                ['institution_id' => null, 'slug' => $slug],
                ['name' => $definition['name'], 'is_system' => true],
            );
            $role->permissions()->sync(array_map(
                static fn (string $permission): int => $permissionIds[$permission],
                $definition['permissions'],
            ));
        }

        foreach (Institution::query()->orderBy('id')->get() as $institution) {
            foreach (BuiltInRoles::institutionRoles() as $slug => $definition) {
                $role = Role::query()->firstOrNew([
                    'institution_id' => $institution->id,
                    'slug' => $slug,
                ]);
                if ($role->exists && ! $role->is_system) {
                    continue;
                }

                $role->fill([
                    'name' => $definition['name'],
                    'is_system' => true,
                ])->save();
                $role->permissions()->sync(array_map(
                    static fn (string $permission): int => $permissionIds[$permission],
                    $definition['permissions'],
                ));
            }
        }
    }
}
