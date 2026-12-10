<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicSession;
use App\Models\Employee;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EmployeeManagementTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'StrongPass1234';

    private Institution $institution;

    private User $admin;

    private string $token;

    private array $academic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        [$this->institution, $this->token, $this->admin] = $this->createTenant(
            'Employee Test School',
            'employee-admin@example.test',
        );
        $this->academic = $this->createAcademicStructure();
    }

    public function test_registration_profile_assignments_and_duplicate_employee_number(): void
    {
        $created = $this->registerEmployee([
            'employee_number' => 'EMP-100',
            'qualifications' => [[
                'qualification' => 'Bachelor of Education',
                'field_of_study' => 'Mathematics',
                'institution_name' => 'Example University',
                'year_completed' => 2020,
            ]],
            'teaching_assignments' => [[
                'academic_session_id' => $this->academic['session'],
                'class_id' => $this->academic['class'],
                'section_id' => $this->academic['section'],
                'subject_name' => 'Mathematics',
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.employee_number', 'EMP-100')
            ->assertJsonPath('data.qualifications.0.qualification', 'Bachelor of Education')
            ->assertJsonPath('data.teaching_assignments.0.subject_name', 'Mathematics')
            ->assertJsonPath('data.employment_history.0.designation', 'Teacher');

        $employeeId = $created->json('data.id');
        $this->tenantRequest()
            ->getJson('/api/v1/employees?q=emp-100&employee_type=teacher')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $employeeId);
        $this->tenantRequest()
            ->getJson("/api/v1/employees/{$employeeId}")
            ->assertOk()
            ->assertJsonPath('data.full_name', 'Test Employee');

        $this->registerEmployee(['employee_number' => 'EMP-100'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee_number');

        $this->tenantRequest()
            ->patchJson("/api/v1/employees/{$employeeId}", [
                'phone' => '+8801700000000',
                'qualifications' => [[
                    'qualification' => 'Master of Education',
                    'field_of_study' => 'Mathematics',
                    'year_completed' => 2023,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.phone', '+8801700000000')
            ->assertJsonPath('data.qualifications.0.qualification', 'Master of Education');
    }

    public function test_employee_ids_are_generated_and_academic_assignment_is_validated(): void
    {
        $first = $this->registerEmployee(['employee_number' => null])->assertCreated();
        $second = $this->registerEmployee(['employee_number' => null])->assertCreated();
        $this->assertStringStartsWith('EMP-', $first->json('data.employee_number'));
        $this->assertNotSame($first->json('data.employee_number'), $second->json('data.employee_number'));

        $this->registerEmployee([
            'employee_number' => 'EMP-BAD-SECTION',
            'teaching_assignments' => [[
                'academic_session_id' => $this->academic['session'],
                'class_id' => $this->academic['class'],
                'section_id' => $this->academic['foreign_section'],
                'subject_name' => 'Mathematics',
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('teaching_assignments.0.section_id');

        $this->tenantRequest()
            ->patchJson('/api/v1/employees/'.$first->json('data.id').'/teaching-assignments', [
                'teaching_assignments' => [[
                    'academic_session_id' => $this->academic['session'],
                    'class_id' => $this->academic['class'],
                    'section_id' => $this->academic['section'],
                    'subject_name' => 'Science',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.teaching_assignments.0.subject_name', 'Science');
    }

    public function test_tenant_isolation_and_role_permissions_cover_employee_endpoints(): void
    {
        $employee = $this->registerEmployee(['employee_number' => 'EMP-PRIVATE'])->assertCreated();
        [$otherInstitution, $otherToken] = $this->createTenant(
            'Other Employee School',
            'other-employee-admin@example.test',
        );
        $foreign = $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id);
        $foreign->getJson('/api/v1/employees/'.$employee->json('data.id'))->assertNotFound();
        $foreign->patchJson('/api/v1/employees/'.$employee->json('data.id'), [
            'full_name' => 'Unauthorized update',
        ])->assertNotFound();

        $teacher = $this->createMemberWithRole('teacher', 'employee-teacher@example.test');
        $teacherToken = $teacher->createToken('employee-test')->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/employees')
            ->assertForbidden();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/employees', [
                'full_name' => 'Denied Employee',
                'designation' => 'Teacher',
                'employee_type' => 'teacher',
                'employment_type' => 'permanent',
                'joined_on' => '2020-01-01',
            ])
            ->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/employees/'.$employee->json('data.id').'/documents')
            ->assertForbidden();
    }

    public function test_employee_documents_are_private_validated_and_tenant_scoped(): void
    {
        Storage::fake('private');
        $employee = $this->registerEmployee(['employee_number' => 'EMP-FILES'])->assertCreated();
        $employeeId = $employee->json('data.id');
        $photo = UploadedFile::fake()->createWithContent(
            'staff.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC'),
        );
        $this->tenantRequest()
            ->post("/api/v1/employees/{$employeeId}/photo", ['photo' => $photo])
            ->assertOk()
            ->assertJsonPath('data.photo_available', true);

        $upload = $this->tenantRequest()
            ->post("/api/v1/employees/{$employeeId}/documents", [
                'category' => 'qualification',
                'document' => UploadedFile::fake()->createWithContent(
                    'degree.pdf',
                    "%PDF-1.4\nEMS employee record\n%%EOF",
                ),
            ])
            ->assertCreated()
            ->assertJsonPath('data.category', 'qualification');
        $documentId = $upload->json('data.id');
        $document = Employee::query()
            ->where('public_id', $employeeId)
            ->firstOrFail()
            ->documents()
            ->where('public_id', $documentId)
            ->firstOrFail();
        Storage::disk('private')->assertExists($document->storage_path);
        $this->tenantRequest()
            ->get("/api/v1/employees/{$employeeId}/documents/{$documentId}/download")
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->tenantRequest()
            ->get("/api/v1/employees/{$employeeId}/photo")
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->tenantRequest()
            ->withHeader('Accept', 'application/json')
            ->post('/api/v1/employees/'.$employeeId.'/documents', [
                'category' => 'other',
                'document' => UploadedFile::fake()->createWithContent('unsafe.php', '<?php echo "bad";'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document');

        [$otherInstitution, $otherToken] = $this->createTenant(
            'Employee File Tenant',
            'employee-files-other@example.test',
        );
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson("/api/v1/employees/{$employeeId}/documents")
            ->assertNotFound();
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->get("/api/v1/employees/{$employeeId}/documents/{$documentId}/download")
            ->assertNotFound();
        $this->assertDatabaseHas('audit_events', ['action' => 'employee.photo_uploaded']);
        $this->assertDatabaseHas('audit_events', ['action' => 'employee.document_uploaded']);
    }

    public function test_transfer_resignation_and_termination_preserve_employment_history(): void
    {
        $employee = $this->registerEmployee(['employee_number' => 'EMP-LIFECYCLE'])->assertCreated();
        $employeeId = $employee->json('data.id');
        $today = now()->toDateString();

        $this->tenantRequest()
            ->postJson("/api/v1/employees/{$employeeId}/transfer", [
                'department' => 'Science',
                'effective_on' => $today,
                'reason' => 'Department reassignment',
            ])
            ->assertOk()
            ->assertJsonPath('data.department', 'Science')
            ->assertJsonPath('data.employment_history.0.department', 'Science')
            ->assertJsonPath('data.employment_history.1.ends_on', now()->subDay()->toDateString());

        $this->tenantRequest()
            ->postJson("/api/v1/employees/{$employeeId}/resign", [
                'effective_on' => $today,
                'reason' => 'Voluntary resignation',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'resigned')
            ->assertJsonPath('data.status_history.0.to', 'resigned');
        $this->assertDatabaseHas('audit_events', ['action' => 'employee.transferred']);
        $this->assertDatabaseHas('audit_events', ['action' => 'employee.resigned']);

        $another = $this->registerEmployee(['employee_number' => 'EMP-TERMINATED'])->assertCreated();
        $this->tenantRequest()
            ->postJson('/api/v1/employees/'.$another->json('data.id').'/transfer', [
                'employment_type' => 'contract',
                'effective_on' => $today,
                'reason' => 'Contract conversion',
            ])
            ->assertOk()
            ->assertJsonPath('data.employment_type', 'contract');
        $this->tenantRequest()
            ->postJson('/api/v1/employees/'.$another->json('data.id').'/terminate', [
                'effective_on' => $today,
                'reason' => 'Employment ended',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'terminated');
    }

    public function test_leave_application_overlap_and_approval_workflow(): void
    {
        $teacher = $this->createMemberWithRole('teacher', 'leave-teacher@example.test');
        $employee = $this->registerEmployee([
            'employee_number' => 'EMP-LEAVE',
            'linked_user_public_id' => $teacher->public_id,
        ])->assertCreated();
        $employeeId = $employee->json('data.id');
        $teacherToken = $teacher->createToken('leave-test')->plainTextToken;
        Auth::forgetGuards();
        $teacherMembership = Membership::query()
            ->where('institution_id', $this->institution->id)
            ->where('user_id', $teacher->id)
            ->firstOrFail();
        $this->assertFalse($teacherMembership->hasPermission('employees.leave.approve'));
        $teacherRequest = $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id);
        $leaveData = [
            'leave_type' => 'annual',
            'starts_on' => now()->addDays(2)->toDateString(),
            'ends_on' => now()->addDays(4)->toDateString(),
            'reason' => 'Family event',
        ];

        $leave = $teacherRequest
            ->postJson("/api/v1/employees/{$employeeId}/leave-applications", $leaveData)
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
        $teacherRequest->getJson('/api/v1/employees/leave-applications')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->withToken($teacherToken)
            ->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.email', $teacher->email);
        $teacherRequest
            ->postJson("/api/v1/employees/{$employeeId}/leave-applications", $leaveData)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('starts_on');
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/employees/leave-applications/'.$leave->json('data.id').'/approve')
            ->assertForbidden();

        Auth::forgetGuards();
        $this->tenantRequest()
            ->postJson('/api/v1/employees/leave-applications/'.$leave->json('data.id').'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $rejection = $teacherRequest
            ->postJson("/api/v1/employees/{$employeeId}/leave-applications", [
                'leave_type' => 'sick',
                'starts_on' => now()->addDays(6)->toDateString(),
                'ends_on' => now()->addDays(7)->toDateString(),
                'reason' => 'Follow-up appointment',
            ])
            ->assertCreated();
        Auth::forgetGuards();
        $this->tenantRequest()
            ->postJson('/api/v1/employees/leave-applications/'.$rejection->json('data.id').'/reject', [
                'reason' => 'Please choose a different date.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.decision_reason', 'Please choose a different date.');
        $this->assertDatabaseHas('audit_events', ['action' => 'employee.leave_submitted']);
        $this->assertDatabaseHas('audit_events', ['action' => 'employee.leave_approved']);
        $this->assertDatabaseHas('audit_events', ['action' => 'employee.leave_rejected']);
    }

    public function test_employee_cannot_approve_own_leave_even_with_manager_permission(): void
    {
        $employee = $this->registerEmployee([
            'employee_number' => 'EMP-SELF-APPROVAL',
            'linked_user_public_id' => $this->admin->public_id,
        ])->assertCreated();
        $leave = $this->tenantRequest()
            ->postJson('/api/v1/employees/'.$employee->json('data.id').'/leave-applications', [
                'leave_type' => 'sick',
                'starts_on' => now()->addDay()->toDateString(),
                'ends_on' => now()->addDay()->toDateString(),
                'reason' => 'Medical leave',
            ])
            ->assertCreated();

        $this->tenantRequest()
            ->postJson('/api/v1/employees/leave-applications/'.$leave->json('data.id').'/approve')
            ->assertForbidden();
    }

    public function test_tenant_payroll_salary_profile_entry_approval_and_report_work(): void
    {
        $employee = $this->registerEmployee(['employee_number' => 'EMP-PAYROLL'])->assertCreated();
        $employeeId = $employee->json('data.id');

        $this->tenantRequest()
            ->postJson("/api/v1/employees/{$employeeId}/salary", [
                'monthly_salary' => 5000000,
                'effective_from' => '2026-01-01',
            ])
            ->assertCreated()
            ->assertJsonPath('data.monthly_salary_minor', 5000000);

        $entry = $this->tenantRequest()
            ->postJson('/api/v1/employees/payroll', [
                'employee_public_id' => $employeeId,
                'period_month' => '2026-12',
                'allowances_minor' => 500000,
                'bonus_minor' => 250000,
                'deductions_minor' => 300000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.net_salary_minor', 5450000)
            ->json('data.id');

        $this->tenantRequest()
            ->postJson("/api/v1/employees/payroll/{$entry}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->tenantRequest()
            ->getJson('/api/v1/employees/payroll?period_month=2026-12')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'approved')
            ->assertJsonPath('data.0.net_salary_minor', 5450000);

        $this->assertDatabaseHas('employee_payroll_entries', [
            'institution_id' => $this->institution->id,
            'period_month' => '2026-12',
            'status' => 'approved',
            'net_salary_minor' => 5450000,
        ]);
    }

    private function registerEmployee(array $overrides = [])
    {
        $data = [
            'employee_type' => 'teacher',
            'full_name' => 'Test Employee',
            'designation' => 'Teacher',
            'employment_type' => 'permanent',
            'joined_on' => '2020-01-01',
            'employee_number' => 'EMP-DEFAULT',
            'qualifications' => [],
            'teaching_assignments' => [],
        ];

        return $this->tenantRequest()
            ->postJson('/api/v1/employees', array_replace($data, $overrides));
    }

    private function createAcademicStructure(): array
    {
        $session = $this->tenantRequest()
            ->postJson('/api/v1/academic-sessions', [
                'name' => '2026-2027',
                'starts_on' => '2026-01-01',
                'ends_on' => '2027-12-31',
                'status' => 'active',
            ])->assertCreated()->json('data.id');
        $class = $this->tenantRequest()
            ->postJson('/api/v1/academic-classes', ['name' => 'Class 5'])
            ->assertCreated()->json('data.id');
        $section = $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$class}/sections", ['name' => 'A'])
            ->assertCreated()->json('data.id');

        [$otherInstitution] = $this->createTenant(
            'Foreign Employee Academics',
            'foreign-employee-academics@example.test',
        );
        $foreignClass = AcademicClass::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $otherInstitution->id,
            'name' => 'Foreign Class',
        ]);
        $foreignSection = \App\Models\AcademicSection::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $otherInstitution->id,
            'class_id' => $foreignClass->id,
            'name' => 'Foreign Section',
        ]);

        return compact('session', 'class', 'section') + ['foreign_section' => $foreignSection->public_id];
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

        return [$institution, $user->createToken('employee-test')->plainTextToken, $user];
    }

    private function createMemberWithRole(string $roleSlug, string $email): User
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Employee Test Member',
            'email' => $email,
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        $role = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', $roleSlug)
            ->firstOrFail();
        $membership->roles()->attach($role, ['institution_id' => $this->institution->id]);
        Auth::forgetGuards();

        return $user;
    }

    private function tenantRequest()
    {
        return $this->withToken($this->token)
            ->withHeader('X-Institution-ID', $this->institution->public_id);
    }
}
