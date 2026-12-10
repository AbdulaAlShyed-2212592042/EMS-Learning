<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TransportManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Institution $institution;
    private Institution $otherInstitution;
    private User $admin;
    private string $token;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        $this->createFixtures();
    }

    public function test_vehicle_capacity_route_order_and_license_rules_are_enforced(): void
    {
        $this->tenantRequest()->postJson('/api/v1/transport/vehicles', [
            'registration_number' => 'BUS-1',
            'capacity' => 0,
        ])->assertUnprocessable();

        $vehicle = $this->tenantRequest()->postJson('/api/v1/transport/vehicles', [
            'registration_number' => 'BUS-1',
            'capacity' => 1,
        ])->assertCreated()->json('data');
        $expiredDriver = $this->tenantRequest()->postJson('/api/v1/transport/drivers', [
            'full_name' => 'Expired Driver',
            'license_number' => 'LICENSE-OLD',
            'license_expires_on' => now()->subDay()->toDateString(),
        ])->assertUnprocessable();
        $this->assertSame(422, $expiredDriver->getStatusCode());

        $driver = $this->createDriver('LICENSE-1');
        $inactiveVehicle = $this->tenantRequest()->postJson('/api/v1/transport/vehicles', [
            'registration_number' => 'BUS-INACTIVE',
            'capacity' => 5,
            'status' => 'inactive',
        ])->assertCreated()->json('data');
        $this->tenantRequest()->postJson('/api/v1/transport/routes', [
            'name' => 'Inactive vehicle route',
            'vehicle_public_id' => $inactiveVehicle['public_id'],
            'driver_public_id' => $driver['public_id'],
            'stops' => [['name' => 'Stop']],
        ])->assertUnprocessable();
        $this->tenantRequest()->postJson('/api/v1/transport/routes', [
            'name' => 'Duplicate stop route',
            'vehicle_public_id' => $vehicle['public_id'],
            'driver_public_id' => $driver['public_id'],
            'stops' => [['name' => 'Main Gate'], ['name' => ' main gate ']],
        ])->assertUnprocessable();
        $this->tenantRequest()->postJson('/api/v1/transport/routes', [
            'name' => 'Route A',
            'vehicle_public_id' => $vehicle['public_id'],
            'driver_public_id' => $driver['public_id'],
            'stops' => [['name' => 'Main Gate'], ['name' => 'School']],
        ])->assertCreated();
    }

    public function test_tenant_scoped_route_assignments_enforce_capacity_and_fee_configuration_is_not_an_invoice(): void
    {
        $route = $this->createRoute(capacity: 1);
        $otherRoute = $this->createRoute();
        $this->tenantRequest()->postJson('/api/v1/transport/assignments', [
            'student_public_id' => $this->student->public_id,
            'route_public_id' => $route['public_id'],
            'stop_public_id' => $otherRoute['stops'][0]['public_id'],
            'starts_on' => today()->toDateString(),
        ])->assertNotFound();
        $this->tenantRequest()->postJson('/api/v1/transport/assignments', [
            'student_public_id' => $this->student->public_id,
            'route_public_id' => $route['public_id'],
            'stop_public_id' => $route['stops'][0]['public_id'],
            'starts_on' => today()->toDateString(),
        ])->assertCreated();

        $otherStudent = $this->createStudent($this->institution, 'Second Student');
        $this->tenantRequest()->postJson('/api/v1/transport/assignments', [
            'student_public_id' => $otherStudent->public_id,
            'route_public_id' => $route['public_id'],
            'stop_public_id' => $route['stops'][0]['public_id'],
            'starts_on' => today()->toDateString(),
        ])->assertConflict();
        $this->tenantRequest()->postJson('/api/v1/transport/assignments', [
            'student_public_id' => $this->student->public_id,
            'route_public_id' => $route['public_id'],
            'stop_public_id' => $route['stops'][1]['public_id'],
            'starts_on' => today()->toDateString(),
        ])->assertConflict();

        $fee = $this->tenantRequest()->postJson('/api/v1/transport/fees', [
            'name' => 'Monthly bus fee',
            'amount_minor' => 125000,
            'billing_period' => 'monthly',
        ])->assertCreated()->json('data');
        $this->tenantRequest()->postJson('/api/v1/transport/fee-assignments', [
            'student_public_id' => $this->student->public_id,
            'fee_public_id' => $fee['public_id'],
        ])->assertCreated()->assertJsonPath('data.invoice_linked', false);
        $this->tenantRequest()->postJson('/api/v1/transport/fee-assignments', [
            'student_public_id' => $this->student->public_id,
            'fee_public_id' => $fee['public_id'],
        ])->assertConflict();
        $this->assertDatabaseCount('transport_fee_assignments', 1);
        $this->assertDatabaseCount('fee_invoices', 0);
        $this->assertDatabaseHas('audit_events', ['action' => 'transport.fee.assigned']);
    }

    public function test_foreign_tenant_records_and_users_without_transport_permission_are_denied(): void
    {
        $foreignVehicle = DB::table('transport_vehicles')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'registration_number' => 'FOREIGN-BUS',
            'capacity' => 10,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $foreignDriver = DB::table('transport_drivers')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'full_name' => 'Foreign Driver',
            'license_number' => 'FOREIGN-LICENSE',
            'license_expires_on' => today()->addYear(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertGreaterThan(0, $foreignVehicle);
        $this->tenantRequest()->postJson('/api/v1/transport/routes', [
            'name' => 'Foreign vehicle route',
            'vehicle_public_id' => DB::table('transport_vehicles')->where('id', $foreignVehicle)->value('public_id'),
            'driver_public_id' => DB::table('transport_drivers')->where('id', $foreignDriver)->value('public_id'),
            'stops' => [['name' => 'Stop']],
        ])->assertNotFound();

        $teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Transport Teacher',
            'email' => 'transport-teacher@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $teacher->id,
            'status' => 'active',
        ]);
        $role = Role::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'name' => 'No Transport Access',
            'slug' => 'no-transport-access',
            'is_system' => false,
            'created_by' => $this->admin->id,
        ]);
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        $this->assertFalse($membership->fresh()->hasPermission('transport.read'));
        app('auth')->forgetGuards();
        $this->withToken($teacher->createToken('teacher')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/transport/routes')->assertForbidden();
    }

    private function createFixtures(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Transport Admin',
            'email' => 'transport-admin@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = $this->createInstitution('Transport Institution', 'transport-institution');
        $this->otherInstitution = $this->createInstitution('Other Transport Institution', 'other-transport');
        $this->seed(DatabaseSeeder::class);
        $role = Role::query()->where('institution_id', $this->institution->id)
            ->where('slug', 'institution_admin')->firstOrFail();
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $this->admin->id,
            'status' => 'active',
        ]);
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        $this->token = $this->admin->createToken('transport-admin')->plainTextToken;
        $this->student = $this->createStudent($this->institution, 'Transport Student');
    }

    private function createInstitution(string $name, string $slug): Institution
    {
        return Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => $name,
            'slug' => $slug,
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
    }

    private function createStudent(Institution $institution, string $name): Student
    {
        return Student::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'student_number' => 'STU-'.Str::upper(Str::random(8)),
            'full_name' => $name,
            'gender' => 'other',
            'date_of_birth' => '2012-01-01',
            'status' => 'admitted',
            'admitted_at' => now(),
        ]);
    }

    private function createVehicle(int $capacity = 10): array
    {
        return $this->tenantRequest()->postJson('/api/v1/transport/vehicles', [
            'registration_number' => 'BUS-'.Str::upper(Str::random(6)),
            'capacity' => $capacity,
        ])->assertCreated()->json('data');
    }

    private function createDriver(string $license = 'LICENSE-1'): array
    {
        return $this->tenantRequest()->postJson('/api/v1/transport/drivers', [
            'full_name' => 'Licensed Driver',
            'license_number' => $license,
            'license_expires_on' => today()->addYear()->toDateString(),
        ])->assertCreated()->json('data');
    }

    private function createRoute(int $capacity = 10): array
    {
        $vehicle = $this->createVehicle($capacity);
        $driver = $this->createDriver('LICENSE-'.Str::upper(Str::random(6)));
        return $this->tenantRequest()->postJson('/api/v1/transport/routes', [
            'name' => 'Route '.Str::upper(Str::random(6)),
            'vehicle_public_id' => $vehicle['public_id'],
            'driver_public_id' => $driver['public_id'],
            'stops' => [['name' => 'North stop'], ['name' => 'School']],
        ])->assertCreated()->json('data');
    }

    private function tenantRequest()
    {
        return $this->withToken($this->token)->withHeader('X-Institution-ID', $this->institution->public_id);
    }
}
