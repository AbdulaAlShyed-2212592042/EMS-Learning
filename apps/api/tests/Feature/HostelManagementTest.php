<?php

namespace Tests\Feature;

use App\Models\Hostel;
use App\Models\HostelRoom;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class HostelManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Institution $institution;
    private Institution $otherInstitution;
    private User $admin;
    private Student $student;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        $this->createFixtures();
    }

    public function test_room_capacity_allocation_release_and_hostel_fees_are_enforced(): void
    {
        $hostel = $this->tenantRequest()->postJson('/api/v1/hostels', [
            'name' => 'Al Noor Hostel',
            'gender' => 'male',
        ])->assertCreated()->json('data');
        $room = $this->tenantRequest()->postJson('/api/v1/hostel/rooms', [
            'hostel_public_id' => $hostel['public_id'],
            'room_number' => '101',
            'bed_capacity' => 1,
        ])->assertCreated()->json('data');

        $allocation = $this->tenantRequest()->postJson('/api/v1/hostel/allocations', [
            'hostel_public_id' => $hostel['public_id'],
            'room_public_id' => $room['public_id'],
            'student_public_id' => $this->student->public_id,
            'starts_on' => today()->toDateString(),
        ])->assertCreated()->json('data');
        $this->assertSame('active', $allocation['status']);

        $secondStudent = $this->createStudent($this->institution, 'Second Hostel Student');
        $this->tenantRequest()->postJson('/api/v1/hostel/allocations', [
            'hostel_public_id' => $hostel['public_id'],
            'room_public_id' => $room['public_id'],
            'student_public_id' => $secondStudent->public_id,
            'starts_on' => today()->toDateString(),
        ])->assertConflict();

        $released = $this->tenantRequest()->postJson("/api/v1/hostel/allocations/{$allocation['public_id']}/release")
            ->assertOk()->json('data');
        $this->assertSame('released', $released['status']);
        $this->assertDatabaseHas('hostel_rooms', ['public_id' => $room['public_id'], 'occupied_beds' => 0]);

        $fee = $this->tenantRequest()->postJson('/api/v1/hostel/fees', [
            'name' => 'Monthly hostel fee',
            'amount_minor' => 150000,
            'billing_period' => 'monthly',
        ])->assertCreated()->json('data');
        $this->tenantRequest()->postJson('/api/v1/hostel/fee-assignments', [
            'student_public_id' => $this->student->public_id,
            'fee_public_id' => $fee['public_id'],
        ])->assertCreated()->assertJsonPath('data.invoice_linked', false);
        $this->tenantRequest()->postJson('/api/v1/hostel/fee-assignments', [
            'student_public_id' => $this->student->public_id,
            'fee_public_id' => $fee['public_id'],
        ])->assertConflict();
        $this->assertDatabaseCount('fee_invoices', 0);
    }

    public function test_foreign_records_and_users_without_hostel_permission_are_denied(): void
    {
        $foreignHostel = Hostel::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Foreign Hostel',
            'gender' => 'mixed',
            'status' => 'active',
        ]);
        $foreignRoom = HostelRoom::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'hostel_id' => $foreignHostel->id,
            'room_number' => 'X1',
            'bed_capacity' => 2,
            'occupied_beds' => 0,
            'status' => 'active',
        ]);
        $foreignStudent = $this->createStudent($this->otherInstitution, 'Foreign Hostel Student');
        $this->tenantRequest()->postJson('/api/v1/hostel/allocations', [
            'hostel_public_id' => $foreignHostel->public_id,
            'room_public_id' => $foreignRoom->public_id,
            'student_public_id' => $foreignStudent->public_id,
            'starts_on' => today()->toDateString(),
        ])->assertNotFound();

        $teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Hostel Teacher',
            'email' => 'hostel-teacher@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $teacher->id,
            'status' => 'active',
        ]);
        $role = Role::query()->where('institution_id', $this->institution->id)->where('slug', 'teacher')->firstOrFail();
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        app('auth')->forgetGuards();
        $this->withToken($teacher->createToken('hostel-teacher')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/hostels')
            ->assertForbidden();
    }

    private function createFixtures(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Hostel Admin',
            'email' => 'hostel-admin@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = $this->createInstitution('Hostel Institution', 'hostel-institution');
        $this->otherInstitution = $this->createInstitution('Other Hostel Institution', 'other-hostel');
        $this->seed(DatabaseSeeder::class);
        $role = Role::query()->where('institution_id', $this->institution->id)->where('slug', 'institution_admin')->firstOrFail();
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $this->admin->id,
            'status' => 'active',
        ]);
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        $this->token = $this->admin->createToken('hostel-admin')->plainTextToken;
        $this->student = $this->createStudent($this->institution, 'Hostel Student');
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
        ]);
    }

    private function createStudent(Institution $institution, string $name): Student
    {
        return Student::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'student_number' => 'HOSTEL-' . Str::upper(Str::random(8)),
            'full_name' => $name,
            'gender' => 'other',
            'date_of_birth' => '2012-01-01',
            'status' => 'admitted',
            'admitted_at' => now(),
        ]);
    }

    private function tenantRequest()
    {
        return $this->withToken($this->token)->withHeader('X-Institution-ID', $this->institution->public_id);
    }
}
