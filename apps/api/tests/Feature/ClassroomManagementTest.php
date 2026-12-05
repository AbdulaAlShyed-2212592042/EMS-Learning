<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicSession;
use App\Models\AcademicSubject;
use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClassroomManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Institution $institution;
    private Institution $otherInstitution;
    private User $admin;
    private AcademicYear $year;
    private AcademicSession $session;
    private AcademicClass $class;
    private AcademicSubject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        $this->createFixtures();
    }

    public function test_admin_can_create_routines_and_assignments(): void
    {
        $token = $this->admin->createToken('classroom-admin')->plainTextToken;
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/classroom/routines', [
                'academic_session_public_id' => $this->session->public_id,
                'class_public_id' => $this->class->public_id,
                'subject_public_id' => $this->subject->public_id,
                'day_of_week' => 1,
                'starts_at' => '09:00',
                'ends_at' => '09:45',
                'room' => 'Room 10',
            ])
            ->assertCreated()
            ->assertJsonPath('data.room', 'Room 10');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/classroom/routines', [
                'academic_session_public_id' => $this->session->public_id,
                'class_public_id' => $this->class->public_id,
                'subject_public_id' => $this->subject->public_id,
                'day_of_week' => 1,
                'starts_at' => '09:30',
                'ends_at' => '10:15',
            ])
            ->assertUnprocessable();

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/classroom/assignments', [
                'academic_session_public_id' => $this->session->public_id,
                'class_public_id' => $this->class->public_id,
                'subject_public_id' => $this->subject->public_id,
                'title' => 'Solve chapter exercises',
                'description' => 'Complete exercises 1 to 10.',
                'assigned_on' => '2026-12-05',
                'due_on' => '2026-12-10',
                'status' => 'published',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Solve chapter exercises');
    }

    public function test_cross_tenant_and_invalid_academic_references_are_denied(): void
    {
        $token = $this->admin->createToken('classroom-admin')->plainTextToken;
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/classroom/routines', [
                'academic_session_public_id' => (string) Str::ulid(),
                'class_public_id' => $this->class->public_id,
                'subject_public_id' => $this->subject->public_id,
                'day_of_week' => 2,
                'starts_at' => '10:00',
                'ends_at' => '10:45',
            ])
            ->assertUnprocessable();

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->otherInstitution->public_id)
            ->getJson('/api/v1/classroom/routines')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_assignment_dates_and_permissions_are_validated(): void
    {
        $token = $this->admin->createToken('classroom-admin')->plainTextToken;
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/classroom/assignments', [
                'academic_session_public_id' => $this->session->public_id,
                'class_public_id' => $this->class->public_id,
                'subject_public_id' => $this->subject->public_id,
                'title' => 'Invalid date',
                'assigned_on' => '2026-12-10',
                'due_on' => '2026-12-05',
            ])
            ->assertUnprocessable();
    }

    public function test_student_cannot_create_assignments(): void
    {
        $student = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Classroom Student',
            'email' => 'classroom-student@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $role = Role::query()->where('institution_id', $this->institution->id)->where('slug', 'student')->firstOrFail();
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $student->id,
            'status' => 'active',
        ]);
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        $this->assertFalse($membership->fresh()->hasPermission('classroom.write'));
        $this->assertEquals(['student'], $membership->fresh()->roles()->pluck('slug')->all());
        $studentToken = $student->createToken('student')->plainTextToken;
        $this->withToken($studentToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'classroom-student@example.test');

        $this->withToken($studentToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/classroom/assignments', [
                'academic_session_public_id' => $this->session->public_id,
                'class_public_id' => $this->class->public_id,
                'subject_public_id' => $this->subject->public_id,
                'title' => 'Unauthorized assignment',
                'assigned_on' => '2026-12-05',
                'due_on' => '2026-12-10',
            ])
            ->assertForbidden();
    }

    private function createFixtures(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Classroom Admin',
            'email' => 'classroom-admin@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Classroom Institution',
            'slug' => 'classroom-institution',
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        $this->otherInstitution = Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Other Classroom Institution',
            'slug' => 'other-classroom-institution',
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
                'user_id' => $institution->id === $this->institution->id ? $this->admin->id : $this->admin->id,
                'status' => 'active',
            ]);
            $membership->roles()->attach($adminRole->id, ['institution_id' => $institution->id]);
        }

        $this->year = AcademicYear::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'active',
        ]);
        $this->session = AcademicSession::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'academic_year_id' => $this->year->id, 'name' => '2026 Session',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'active',
        ]);
        $this->class = AcademicClass::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'name' => 'Class 5', 'level' => 'Primary', 'status' => 'active',
        ]);
        $this->subject = AcademicSubject::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'code' => 'MATH5', 'name' => 'Mathematics', 'subject_type' => 'compulsory', 'status' => 'active',
        ]);
    }
}
