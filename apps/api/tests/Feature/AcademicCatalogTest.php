<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicSession;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AcademicCatalogTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'StrongPass1234';

    private Institution $institution;

    private string $token;

    private array $academic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        [$this->institution, $this->token] = $this->createTenant('Academic School', 'academic-admin@example.test');
        $this->academic = $this->createAcademicStructure();
    }

    public function test_department_and_subject_codes_are_tenant_scoped_and_catalog_is_exposed(): void
    {
        $department = $this->tenantRequest()
            ->postJson('/api/v1/academic-departments', [
                'code' => 'SCI',
                'name' => 'Science',
                'name_bn' => 'বিজ্ঞান',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->tenantRequest()
            ->postJson('/api/v1/academic-departments', ['code' => 'SCI', 'name' => 'Duplicate'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $subject = $this->tenantRequest()
            ->postJson('/api/v1/academic-subjects', [
                'code' => 'phy-101',
                'name' => 'Physics',
                'name_bn' => 'পদার্থবিজ্ঞান',
                'subject_type' => 'compulsory',
                'department_public_id' => $department,
                'credit_hours' => 4,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'PHY-101')
            ->assertJsonPath('data.department.id', $department)
            ->json('data.id');

        $this->tenantRequest()
            ->postJson('/api/v1/academic-subjects', ['code' => 'PHY-101', 'name' => 'Duplicate'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->tenantRequest()
            ->patchJson("/api/v1/academic-departments/{$department}", ['name' => 'Science and Technology'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Science and Technology');
        $this->tenantRequest()
            ->patchJson("/api/v1/academic-subjects/{$subject}", ['name' => 'General Physics'])
            ->assertOk()
            ->assertJsonPath('data.name', 'General Physics');
        $this->tenantRequest()
            ->getJson('/api/v1/academic-structure')
            ->assertOk()
            ->assertJsonPath('data.departments.0.id', $department)
            ->assertJsonPath('data.subjects.0.id', $subject);
        $this->assertDatabaseHas('audit_events', ['action' => 'academic.department_updated']);
        $this->assertDatabaseHas('audit_events', ['action' => 'academic.subject_updated']);
    }

    public function test_subject_offerings_replace_active_rows_without_losing_history(): void
    {
        $firstSubject = $this->tenantRequest()
            ->postJson('/api/v1/academic-subjects', ['code' => 'ENG-1', 'name' => 'English'])
            ->assertCreated()
            ->json('data.id');
        $secondSubject = $this->tenantRequest()
            ->postJson('/api/v1/academic-subjects', ['code' => 'MATH-1', 'name' => 'Mathematics'])
            ->assertCreated()
            ->json('data.id');

        $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$this->academic['class']}/subjects", [
                'academic_session_id' => $this->academic['session'],
                'subjects' => [
                    ['subject_public_id' => $firstSubject, 'is_compulsory' => true],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$this->academic['class']}/subjects", [
                'academic_session_id' => $this->academic['session'],
                'subjects' => [
                    ['subject_public_id' => $secondSubject, 'is_compulsory' => false],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.0.subject.id', $secondSubject)
            ->assertJsonPath('data.0.is_compulsory', false);

        $this->assertDatabaseHas('academic_class_subjects', [
            'institution_id' => $this->institution->id,
            'subject_id' => \App\Models\AcademicSubject::query()->where('public_id', $firstSubject)->value('id'),
            'ends_on' => now()->toDateString(),
        ]);
        $this->tenantRequest()
            ->getJson('/api/v1/academic-structure')
            ->assertOk()
            ->assertJsonCount(1, 'data.class_subjects');
    }

    public function test_class_teacher_requires_active_same_tenant_teacher_and_valid_class_section(): void
    {
        $teacher = $this->tenantRequest()
            ->postJson('/api/v1/employees', [
                'employee_number' => 'T-001',
                'employee_type' => 'teacher',
                'full_name' => 'Active Teacher',
                'designation' => 'Teacher',
                'employment_type' => 'permanent',
                'joined_on' => now()->toDateString(),
            ])
            ->assertCreated()
            ->json('data.id');

        Auth::forgetGuards();
        $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$this->academic['class']}/class-teacher", [
                'academic_session_id' => $this->academic['session'],
                'section_id' => $this->academic['section'],
                'employee_public_id' => $teacher,
                'starts_on' => now()->toDateString(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.teacher.id', $teacher);

        $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$this->academic['classTwo']}/class-teacher", [
                'academic_session_id' => $this->academic['session'],
                'section_id' => $this->academic['section'],
                'employee_public_id' => $teacher,
                'starts_on' => now()->toDateString(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('section_id');

        [$otherInstitution, $otherToken] = $this->createTenant('Foreign Academic School', 'foreign-academic@example.test');
        Auth::forgetGuards();
        $foreignTeacher = $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->postJson('/api/v1/employees', [
                'employee_number' => 'T-001',
                'employee_type' => 'teacher',
                'full_name' => 'Foreign Teacher',
                'designation' => 'Teacher',
                'employment_type' => 'permanent',
                'joined_on' => now()->toDateString(),
            ])
            ->assertCreated()
            ->json('data.id');

        Auth::forgetGuards();
        $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$this->academic['class']}/class-teacher", [
                'academic_session_id' => $this->academic['session'],
                'employee_public_id' => $foreignTeacher,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee_public_id');
    }

    public function test_academic_write_permission_is_required_and_catalog_reads_are_tenant_scoped(): void
    {
        [$otherInstitution, $otherToken] = $this->createTenant('Other Academic School', 'other-academic@example.test');
        $department = $this->tenantRequest()
            ->postJson('/api/v1/academic-departments', ['code' => 'ART', 'name' => 'Arts'])
            ->assertCreated()
            ->json('data.id');

        Auth::forgetGuards();
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson('/api/v1/academic-departments')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Read Only Teacher',
            'email' => 'academic-teacher@example.test',
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $teacher->id,
            'status' => 'active',
        ]);
        $role = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', 'teacher')
            ->firstOrFail();
        $membership->roles()->attach($role, ['institution_id' => $this->institution->id]);
        Auth::forgetGuards();
        $teacherToken = $teacher->createToken('academic-read-only')->plainTextToken;

        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/academic-structure')
            ->assertOk();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/academic-years')
            ->assertOk();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/academic-years', [
                'name' => 'Teacher Forbidden Year',
                'starts_on' => '2028-01-01',
                'ends_on' => '2028-12-31',
            ])
            ->assertForbidden();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/academic-departments', ['name' => 'Unauthorized'])
            ->assertForbidden();

        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->patchJson("/api/v1/academic-departments/{$department}", ['name' => 'Foreign mutation'])
            ->assertNotFound();
    }

    public function test_session_and_class_capacity_updates_are_validated_and_audited(): void
    {
        $this->tenantRequest()
            ->patchJson("/api/v1/academic-sessions/{$this->academic['session']}", [
                'starts_on' => '2026-02-01',
                'ends_on' => '2027-12-31',
                'status' => 'closed',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->tenantRequest()
            ->patchJson("/api/v1/academic-classes/{$this->academic['class']}", ['capacity' => 35])
            ->assertOk()
            ->assertJsonPath('data.capacity', 35);

        $this->tenantRequest()
            ->patchJson("/api/v1/academic-classes/{$this->academic['class']}/sections/{$this->academic['section']}", ['capacity' => 25])
            ->assertOk()
            ->assertJsonPath('data.capacity', 25);

        $this->tenantRequest()
            ->patchJson("/api/v1/academic-sessions/{$this->academic['session']}", [
                'starts_on' => '2027-12-31',
                'ends_on' => '2026-01-01',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_on');

        $this->assertDatabaseHas('audit_events', ['action' => 'academic.session_updated']);
        $this->assertDatabaseHas('audit_events', ['action' => 'academic.class_updated']);
        $this->assertDatabaseHas('audit_events', ['action' => 'academic.section_updated']);
    }

    public function test_years_and_class_levels_are_searchable_tenant_scoped_and_assignable(): void
    {
        $year = $this->tenantRequest()
            ->postJson('/api/v1/academic-years', [
                'name' => 'Senior Academic Year',
                'starts_on' => '2028-01-01',
                'ends_on' => '2028-12-31',
                'status' => 'active',
            ])
            ->assertCreated()
            ->json('data.id');
        $session = $this->tenantRequest()
            ->postJson('/api/v1/academic-sessions', [
                'academic_year_id' => $year,
                'name' => 'Senior Term One',
                'starts_on' => '2028-01-01',
                'ends_on' => '2028-06-30',
                'status' => 'active',
            ])
            ->assertCreated()
            ->assertJsonPath('data.academic_year.id', $year)
            ->json('data.id');
        $level = $this->tenantRequest()
            ->postJson('/api/v1/academic-class-levels', [
                'code' => 'SENIOR',
                'name' => 'Senior Level',
                'name_bn' => 'উচ্চ স্তর',
                'sort_order' => 3,
            ])
            ->assertCreated()
            ->json('data.id');
        $class = $this->tenantRequest()
            ->postJson('/api/v1/academic-classes', [
                'name' => 'Senior Class A',
                'level_public_id' => $level,
                'capacity' => 20,
            ])
            ->assertCreated()
            ->assertJsonPath('data.academic_level.id', $level)
            ->json('data.id');

        $this->tenantRequest()
            ->getJson('/api/v1/academic-years?q=Senior&status=active&per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $year);
        $this->tenantRequest()
            ->getJson('/api/v1/academic-class-levels?q=Senior&per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $level);
        $this->tenantRequest()
            ->getJson("/api/v1/academic-classes?q=Senior&level_id={$level}&per_page=1")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $class);
        $this->tenantRequest()
            ->getJson('/api/v1/academic-sessions?academic_year_id='.$year)
            ->assertOk()
            ->assertJsonPath('data.0.id', $session);

        [$otherInstitution, $otherToken] = $this->createTenant('Academic Tenant Isolation', 'academic-isolation@example.test');
        Auth::forgetGuards();
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson('/api/v1/academic-years?q=Senior')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->patchJson("/api/v1/academic-class-levels/{$level}", ['status' => 'inactive'])
            ->assertNotFound();

        Auth::forgetGuards();
        $this->tenantRequest()
            ->patchJson("/api/v1/academic-class-levels/{$level}", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
        $this->tenantRequest()
            ->postJson('/api/v1/academic-classes', [
                'name' => 'Class with inactive level',
                'level_public_id' => $level,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('level_public_id');
        $this->assertDatabaseHas('audit_events', ['action' => 'academic.year_created']);
        $this->assertDatabaseHas('audit_events', ['action' => 'academic.class_level_updated']);
    }

    public function test_section_subject_offerings_are_isolated_and_teacher_assignments_use_offered_subjects(): void
    {
        $sectionTwo = $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$this->academic['class']}/sections", ['name' => 'B'])
            ->assertCreated()
            ->json('data.id');
        $subject = $this->tenantRequest()
            ->postJson('/api/v1/academic-subjects', ['code' => 'SCI-1', 'name' => 'Science'])
            ->assertCreated()
            ->json('data.id');
        $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$this->academic['class']}/subjects", [
                'academic_session_id' => $this->academic['session'],
                'section_id' => $this->academic['section'],
                'subjects' => [['subject_public_id' => $subject]],
            ])
            ->assertOk()
            ->assertJsonPath('data.0.section.id', $this->academic['section']);

        $teacher = $this->tenantRequest()
            ->postJson('/api/v1/employees', [
                'employee_number' => 'T-SCI',
                'employee_type' => 'teacher',
                'full_name' => 'Science Teacher',
                'designation' => 'Teacher',
                'employment_type' => 'permanent',
                'joined_on' => now()->toDateString(),
            ])
            ->assertCreated()
            ->json('data.id');
        Auth::forgetGuards();
        $this->tenantRequest()
            ->patchJson("/api/v1/employees/{$teacher}/teaching-assignments", [
                'teaching_assignments' => [[
                    'academic_session_id' => $this->academic['session'],
                    'class_id' => $this->academic['class'],
                    'section_id' => $this->academic['section'],
                    'subject_public_id' => $subject,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.teaching_assignments.0.subject.id', $subject);
        $this->tenantRequest()
            ->patchJson("/api/v1/employees/{$teacher}/teaching-assignments", [
                'teaching_assignments' => [[
                    'academic_session_id' => $this->academic['session'],
                    'class_id' => $this->academic['class'],
                    'section_id' => $sectionTwo,
                    'subject_public_id' => $subject,
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('teaching_assignments');

        $this->tenantRequest()
            ->getJson('/api/v1/academic-structure')
            ->assertOk()
            ->assertJsonPath('data.class_subjects.0.section.id', $this->academic['section']);
    }

    public function test_enrollment_report_counts_admissions_by_academic_year_and_inactive_assignments_are_rejected(): void
    {
        $yearId = \App\Models\AcademicYear::query()
            ->where('institution_id', $this->institution->id)
            ->where('name', '2026-2027')
            ->value('public_id');
        $admission = $this->tenantRequest()
            ->postJson('/api/v1/students', [
                'full_name' => 'Academic Report Student',
                'gender' => 'female',
                'date_of_birth' => '2013-04-15',
                'academic_session_id' => $this->academic['session'],
                'class_id' => $this->academic['class'],
                'section_id' => $this->academic['section'],
                'roll_number' => 'REPORT-1',
            ])
            ->assertCreated()
            ->assertJsonPath('data.enrollments.0.academic_session.academic_year.id', $yearId);
        $student = $admission->json('data.id');

        $this->tenantRequest()
            ->getJson("/api/v1/academic-reports/enrollment-summary?academic_year_id={$yearId}")
            ->assertOk()
            ->assertJsonPath('meta.pending_admission_count', 1);
        $this->tenantRequest()
            ->postJson("/api/v1/students/{$student}/approve", [])
            ->assertOk();
        $this->tenantRequest()
            ->getJson("/api/v1/academic-reports/enrollment-summary?academic_session_id={$this->academic['session']}")
            ->assertOk()
            ->assertJsonPath('meta.active_enrollment_count', 1);

        $this->tenantRequest()
            ->patchJson("/api/v1/academic-classes/{$this->academic['class']}", ['status' => 'inactive'])
            ->assertOk();
        $this->tenantRequest()
            ->postJson('/api/v1/students', [
                'full_name' => 'Blocked Inactive Class Student',
                'gender' => 'female',
                'date_of_birth' => '2013-04-15',
                'academic_session_id' => $this->academic['session'],
                'class_id' => $this->academic['class'],
                'roll_number' => 'REPORT-2',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('class_id');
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
            ->postJson('/api/v1/academic-classes', ['name' => 'Class 5', 'capacity' => 40])
            ->assertCreated()
            ->json('data.id');
        $section = $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$class}/sections", ['name' => 'A', 'capacity' => 30])
            ->assertCreated()
            ->json('data.id');
        $classTwo = $this->tenantRequest()
            ->postJson('/api/v1/academic-classes', ['name' => 'Class 6'])
            ->assertCreated()
            ->json('data.id');

        return compact('session', 'class', 'section', 'classTwo');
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

        return [$institution, $user->createToken('academic-test')->plainTextToken];
    }

    private function tenantRequest()
    {
        return $this->withToken($this->token)
            ->withHeader('X-Institution-ID', $this->institution->public_id);
    }
}
