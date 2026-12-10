<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AttendanceManagementTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'StrongPass1234';

    private Institution $institution;

    private string $token;

    private array $academic;

    private string $studentId;

    private string $employeeId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        [$this->institution, $this->token] = $this->createTenant('Attendance School', 'attendance-admin@example.test');
        $this->academic = $this->createAcademicStructure();
        $this->studentId = $this->admitStudent();
        $this->employeeId = $this->registerEmployee();
    }

    public function test_student_attendance_can_be_marked_updated_and_listed_without_duplicates(): void
    {
        $date = now()->toDateString();
        $this->tenantRequest()
            ->getJson($this->studentAttendanceUrl($date))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.marked', 0)
            ->assertJsonPath('data.0.status', null);

        $this->tenantRequest()
            ->putJson('/api/v1/attendance/students', [
                ...$this->academic,
                'attendance_date' => $date,
                'records' => [[
                    'student_public_id' => $this->studentId,
                    'status' => 'absent',
                    'remarks' => 'Guardian notified',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('meta.recorded', 1)
            ->assertJsonPath('data.0.status', 'absent');

        $this->tenantRequest()
            ->putJson('/api/v1/attendance/students', [
                ...$this->academic,
                'attendance_date' => $date,
                'records' => [[
                    'student_public_id' => $this->studentId,
                    'status' => 'late',
                    'remarks' => 'Arrived after assembly',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.0.status', 'late');

        $this->tenantRequest()
            ->getJson($this->studentAttendanceUrl($date))
            ->assertOk()
            ->assertJsonPath('meta.marked', 1)
            ->assertJsonPath('data.0.status', 'late')
            ->assertJsonPath('data.0.remarks', 'Arrived after assembly');

        $this->assertDatabaseCount('student_attendance_records', 1);
        $this->assertDatabaseHas('audit_events', ['action' => 'attendance.student_marked']);
        $this->assertDatabaseHas('audit_events', ['action' => 'attendance.student_updated']);
        $this->assertDatabaseHas('audit_events', ['action' => 'attendance.student_batch_saved']);
    }

    public function test_student_attendance_rejects_foreign_students_and_mismatched_sections(): void
    {
        [$foreignInstitution, $foreignToken] = $this->createTenant('Foreign Attendance School', 'foreign-attendance@example.test');
        Auth::forgetGuards();
        $foreignSession = $this->createForeignAcademicSession($foreignInstitution, $foreignToken);
        $foreignClass = $this->createForeignAcademicClass($foreignInstitution, $foreignToken);
        $foreignStudentId = $this->withToken($foreignToken)
            ->withHeader('X-Institution-ID', $foreignInstitution->public_id)
            ->postJson('/api/v1/students', [
                'full_name' => 'Foreign Student',
                'gender' => 'female',
                'date_of_birth' => '2013-04-15',
                'academic_session_id' => $foreignSession,
                'class_id' => $foreignClass,
                'roll_number' => '1',
            ])
            ->assertCreated()
            ->json('data.id');

        Auth::forgetGuards();
        $date = now()->toDateString();
        $this->tenantRequest()
            ->putJson('/api/v1/attendance/students', [
                ...$this->academic,
                'attendance_date' => $date,
                'records' => [['student_public_id' => $foreignStudentId, 'status' => 'present']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('records.0.student_public_id');

        $classTwo = $this->tenantRequest()
            ->postJson('/api/v1/academic-classes', ['name' => 'Class 6'])
            ->assertCreated()
            ->json('data.id');
        $sectionTwo = $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$classTwo}/sections", ['name' => 'B'])
            ->assertCreated()
            ->json('data.id');
        $this->tenantRequest()
            ->getJson($this->studentAttendanceUrl($date, $sectionTwo))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('section_id');

        $this->assertDatabaseCount('student_attendance_records', 0);
    }

    public function test_employee_attendance_and_daily_report_return_absence_history(): void
    {
        $date = now()->toDateString();
        $this->tenantRequest()
            ->getJson("/api/v1/attendance/employees?attendance_date={$date}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.marked', 0);

        $this->tenantRequest()
            ->putJson('/api/v1/attendance/employees', [
                'attendance_date' => $date,
                'records' => [[
                    'employee_public_id' => $this->employeeId,
                    'status' => 'absent',
                    'remarks' => 'Approved leave',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.0.status', 'absent');

        $this->tenantRequest()
            ->getJson("/api/v1/attendance/reports?scope=employee&from={$date}&to={$date}")
            ->assertOk()
            ->assertJsonPath('data.summary.0.status', 'absent')
            ->assertJsonPath('data.summary.0.count', 1)
            ->assertJsonPath('data.absent.data.0.employee_id', $this->employeeId);
        $this->tenantRequest()
            ->get("/api/v1/attendance/reports/export.pdf?scope=employee&from={$date}&to={$date}")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->tenantRequest()
            ->get("/api/v1/attendance/reports/export.xlsx?scope=employee&from={$date}&to={$date}")
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->tenantRequest()
            ->putJson('/api/v1/attendance/students', [
                ...$this->academic,
                'attendance_date' => $date,
                'records' => [['student_public_id' => $this->studentId, 'status' => 'absent']],
            ])
            ->assertOk();
        $this->tenantRequest()
            ->getJson("/api/v1/attendance/reports?scope=student&from={$date}&to={$date}&class_id={$this->academic['class_id']}")
            ->assertOk()
            ->assertJsonPath('data.summary.0.status', 'absent')
            ->assertJsonPath('data.absent.data.0.student_id', $this->studentId);

        $this->assertDatabaseHas('audit_events', ['action' => 'attendance.employee_marked']);
        $this->assertDatabaseHas('audit_events', ['action' => 'attendance.employee_batch_saved']);
    }

    public function test_student_can_read_only_own_attendance_history(): void
    {
        $student = Student::query()->where('public_id', $this->studentId)->firstOrFail();
        $student->forceFill(['email' => 'attendance-student@example.test'])->save();
        $date = now()->toDateString();
        $this->tenantRequest()
            ->putJson('/api/v1/attendance/students', [
                ...$this->academic,
                'attendance_date' => $date,
                'records' => [[
                    'student_public_id' => $this->studentId,
                    'status' => 'absent',
                ]],
            ])
            ->assertOk();

        $studentUser = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Attendance Student',
            'email' => 'attendance-student@example.test',
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $studentUser->id,
            'status' => 'active',
        ]);
        $studentRole = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', 'student')
            ->firstOrFail();
        $membership->roles()->attach($studentRole->id, ['institution_id' => $this->institution->id]);

        Auth::forgetGuards();
        $this->withToken($studentUser->createToken('attendance-student')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/attendance/me')
            ->assertOk()
            ->assertJsonPath('data.0.student.id', $this->studentId)
            ->assertJsonPath('data.0.status', 'absent')
            ->assertJsonPath('data.0.class', 'Class 5');

        $guardianEmail = 'attendance-parent@example.test';
        $guardianId = DB::table('guardians')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'full_name' => 'Attendance Parent',
            'email' => $guardianEmail,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('student_guardians')->insert([
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'guardian_id' => $guardianId,
            'relationship' => 'parent',
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $parentUser = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Attendance Parent',
            'email' => $guardianEmail,
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        $parentMembership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $parentUser->id,
            'status' => 'active',
        ]);
        $parentRole = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', 'parent')
            ->firstOrFail();
        $parentMembership->roles()->attach($parentRole->id, ['institution_id' => $this->institution->id]);

        Auth::forgetGuards();
        $this->withToken($parentUser->createToken('attendance-parent')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/attendance/me')
            ->assertOk()
            ->assertJsonPath('data.0.student.id', $this->studentId)
            ->assertJsonPath('data.0.status', 'absent');
    }

    public function test_attendance_permissions_and_tenant_resolution_are_enforced(): void
    {
        [$otherInstitution, $otherToken] = $this->createTenant('Other Attendance School', 'other-attendance@example.test');
        Auth::forgetGuards();
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson($this->studentAttendanceUrl(now()->toDateString()))
            ->assertUnprocessable();

        $accountant = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Attendance Restricted Accountant',
            'email' => 'attendance-accountant@example.test',
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $accountant->id,
            'status' => 'active',
        ]);
        $role = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', 'accountant')
            ->firstOrFail();
        $membership->roles()->attach($role, ['institution_id' => $this->institution->id]);
        Auth::forgetGuards();
        $accountantToken = $accountant->createToken('attendance-accountant')->plainTextToken;

        $this->withToken($accountantToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/attendance/employees?attendance_date='.now()->toDateString())
            ->assertForbidden();
        $this->withToken($accountantToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->putJson('/api/v1/attendance/employees', [
                'attendance_date' => now()->toDateString(),
                'records' => [['employee_public_id' => $this->employeeId, 'status' => 'present']],
            ])
            ->assertForbidden();

        $studentUser = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Attendance Student',
            'email' => 'attendance-student@example.test',
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        $studentMembership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $studentUser->id,
            'status' => 'active',
        ]);
        $studentRole = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', 'student')
            ->firstOrFail();
        $studentMembership->roles()->attach($studentRole, ['institution_id' => $this->institution->id]);
        Auth::forgetGuards();
        $studentToken = $studentUser->createToken('attendance-student')->plainTextToken;
        $this->withToken($studentToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson($this->studentAttendanceUrl(now()->toDateString()))
            ->assertForbidden();
    }

    public function test_report_date_window_and_session_boundaries_are_validated(): void
    {
        $this->tenantRequest()
            ->getJson('/api/v1/attendance/reports?scope=student&from=2026-01-01&to=2026-02-02')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->tenantRequest()
            ->getJson($this->studentAttendanceUrl('2025-12-31'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance_date');
    }

    private function createAcademicStructure(): array
    {
        $session = $this->tenantRequest()
            ->postJson('/api/v1/academic-sessions', [
                'name' => '2026-2027',
                'starts_on' => '2026-01-01',
                'ends_on' => '2027-12-31',
                'status' => 'active',
            ])
            ->assertCreated()
            ->json('data.id');
        $class = $this->tenantRequest()
            ->postJson('/api/v1/academic-classes', ['name' => 'Class 5'])
            ->assertCreated()
            ->json('data.id');
        $section = $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$class}/sections", ['name' => 'A'])
            ->assertCreated()
            ->json('data.id');

        return [
            'academic_session_id' => $session,
            'class_id' => $class,
            'section_id' => $section,
        ];
    }

    private function admitStudent(): string
    {
        $response = $this->tenantRequest()
            ->postJson('/api/v1/students', [
                ...$this->academic,
                'full_name' => 'Attendance Test Student',
                'student_number' => 'ATT-001',
                'gender' => 'female',
                'date_of_birth' => '2013-04-15',
                'roll_number' => '1',
            ])
            ->assertCreated();
        $id = $response->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$id}/approve")->assertOk();

        return $id;
    }

    private function registerEmployee(): string
    {
        return $this->tenantRequest()
            ->postJson('/api/v1/employees', [
                'employee_number' => 'EMP-ATT-001',
                'employee_type' => 'staff',
                'full_name' => 'Attendance Test Employee',
                'designation' => 'Administrator',
                'employment_type' => 'permanent',
                'joined_on' => now()->toDateString(),
            ])
            ->assertCreated()
            ->json('data.id');
    }

    private function createTenant(string $name, string $email): array
    {
        $response = $this->postJson('/api/v1/institutions/register', [
            'institution_name' => $name,
            'institution_type' => 'school',
            'admin_name' => 'Institution Administrator',
            'admin_email' => $email,
            'admin_password' => self::PASSWORD,
            'admin_password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $institution = Institution::query()
            ->where('public_id', $response->json('data.institution.id'))
            ->firstOrFail();
        $institution->update(['status' => 'active']);
        $user = User::query()->where('email', $email)->firstOrFail();

        return [$institution, $user->createToken('attendance-test')->plainTextToken];
    }

    private function createForeignAcademicSession(Institution $institution, string $token): string
    {
        return $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson('/api/v1/academic-sessions', [
                'name' => 'Foreign 2026',
                'starts_on' => '2026-01-01',
                'ends_on' => '2027-12-31',
            ])
            ->assertCreated()
            ->json('data.id');
    }

    private function createForeignAcademicClass(Institution $institution, string $token): string
    {
        return $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson('/api/v1/academic-classes', ['name' => 'Foreign Class'])
            ->assertCreated()
            ->json('data.id');
    }

    private function studentAttendanceUrl(string $date, ?string $sectionId = null): string
    {
        $query = http_build_query([
            ...$this->academic,
            'attendance_date' => $date,
            'section_id' => $sectionId ?? $this->academic['section_id'],
        ]);

        return "/api/v1/attendance/students?{$query}";
    }

    private function tenantRequest()
    {
        return $this->withToken($this->token)
            ->withHeader('X-Institution-ID', $this->institution->public_id);
    }
}
