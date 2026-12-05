<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Membership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RoleManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Institution $institution;
    private Institution $otherInstitution;
    private User $admin;
    private User $otherAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        $this->createFixtures();
    }

    public function test_admin_can_create_update_assign_and_delete_a_custom_role(): void
    {
        $permission = Permission::query()->where('slug', 'results.read')->firstOrFail();
        $token = $this->admin->createToken('role-admin')->plainTextToken;
        $created = $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/institution/roles', [
                'name' => 'Examination Officer',
                'permissions' => [$permission->id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Examination Officer');
        $roleId = $created->json('data.id');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->patchJson("/api/v1/institution/roles/{$roleId}", [
                'name' => 'Result Officer',
                'permissions' => [$permission->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Result Officer');

        $member = Membership::query()
            ->where('institution_id', $this->institution->id)
            ->where('user_id', $this->otherAdmin->id)
            ->first();
        if ($member === null) {
            $member = Membership::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $this->institution->id,
                'user_id' => $this->otherAdmin->id,
                'status' => 'active',
            ]);
        }
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/institution/members/{$member->public_id}/roles", [
                'role_public_id' => $roleId,
            ])
            ->assertOk();

        $this->assertDatabaseHas('membership_roles', [
            'membership_id' => $member->id,
            'institution_id' => $this->institution->id,
            'role_id' => Role::query()->where('public_id', $roleId)->firstOrFail()->id,
        ]);

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->deleteJson("/api/v1/institution/roles/{$roleId}")
            ->assertConflict();
        $member->roles()->detach();
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->deleteJson("/api/v1/institution/roles/{$roleId}")
            ->assertOk();
    }

    public function test_builtin_role_cannot_be_modified_or_deleted(): void
    {
        $role = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', 'institution_admin')
            ->firstOrFail();
        $token = $this->admin->createToken('role-admin')->plainTextToken;
        $permission = Permission::query()->where('slug', 'results.read')->firstOrFail();

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->patchJson("/api/v1/institution/roles/{$role->public_id}", [
                'name' => 'Changed Admin',
                'permissions' => [$permission->id],
            ])
            ->assertConflict();
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->deleteJson("/api/v1/institution/roles/{$role->public_id}")
            ->assertConflict();
    }

    public function test_other_tenant_role_ids_are_denied_and_platform_permissions_are_rejected(): void
    {
        $otherRole = Role::query()
            ->where('institution_id', $this->otherInstitution->id)
            ->where('slug', 'institution_admin')
            ->firstOrFail();
        $token = $this->admin->createToken('role-admin')->plainTextToken;

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson("/api/v1/institution/roles")
            ->assertOk();
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->patchJson("/api/v1/institution/roles/{$otherRole->public_id}", [
                'name' => 'Foreign Role',
            ])
            ->assertNotFound();

        $platform = Permission::query()->where('slug', 'platform.institutions.approve')->firstOrFail();
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/institution/roles', [
                'name' => 'Impossible Role',
                'permissions' => [$platform->id],
            ])
            ->assertConflict();
    }

    private function createFixtures(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Role Admin',
            'email' => 'role-admin@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->otherAdmin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Role Member',
            'email' => 'role-member@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Role Institution',
            'slug' => 'role-institution',
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        $this->otherInstitution = Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Other Role Institution',
            'slug' => 'other-role-institution',
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        $this->seed(DatabaseSeeder::class);

        foreach ([$this->institution, $this->otherInstitution] as $institution) {
            $adminRole = Role::query()->where('institution_id', $institution->id)->where('slug', 'institution_admin')->firstOrFail();
            $membership = Membership::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'user_id' => $institution->id === $this->institution->id ? $this->admin->id : $this->otherAdmin->id,
                'status' => 'active',
            ]);
            $membership->roles()->attach($adminRole->id, ['institution_id' => $institution->id]);
        }
    }
}
