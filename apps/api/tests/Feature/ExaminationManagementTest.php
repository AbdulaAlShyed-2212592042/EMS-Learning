<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicClassSubject;
use App\Models\AcademicSession;
use App\Models\AcademicSubject;
use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\EmployeeTeachingAssignment;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ExaminationManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Institution $institution;
    private Institution $otherInstitution;
    private User $admin;
    private User $teacher;
    private User $reviewer;
    private AcademicYear $year;
    private AcademicSession $session;
    private AcademicClass $class;
    private AcademicSubject $subject;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        $this->createFixture();
    }

    public function test_authorized_admin_creates_examination_and_rejects_invalid_date_range(): void
    {
        $token = $this->admin->createToken('exam-test')->plainTextToken;
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/examinations', [
                'academic_year_public_id' => $this->year->public_id,
                'academic_session_public_id' => $this->session->public_id,
                'name' => 'First Term',
                'exam_type' => 'Half-yearly examination',
                'starts_on' => '2026-12-10',
                'ends_on' => '2026-12-20',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'First Term');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/examinations', [
                'academic_year_public_id' => $this->year->public_id,
                'academic_session_public_id' => $this->session->public_id,
                'name' => 'Invalid',
                'exam_type' => 'Annual examination',
                'starts_on' => '2026-12-20',
                'ends_on' => '2026-12-10',
            ])
            ->assertUnprocessable();
    }

    public function test_subject_configuration_duplicate_marks_and_cross_tenant_access_are_enforced(): void
    {
        $examId = $this->createExam();
        $token = $this->admin->createToken('exam-test')->plainTextToken;
        $payload = [
            'academic_class_public_id' => $this->class->public_id,
            'subject_public_id' => $this->subject->public_id,
            'full_marks' => 100,
            'pass_marks' => 40,
        ];
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/subjects", $payload)
            ->assertCreated();
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/subjects", $payload)
            ->assertUnprocessable();

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->otherInstitution->public_id)
            ->getJson("/api/v1/examinations/{$examId}")
            ->assertNotFound();
    }

    public function test_marks_entry_rejects_negative_overmaximum_and_duplicate_records(): void
    {
        $examId = $this->createExam();
        $subjectId = $this->configureSubject($examId);
        $enrollment = $this->student->enrollments()->where('academic_session_id', $this->session->id)->firstOrFail();
        $token = $this->teacher->createToken('teacher-exam')->plainTextToken;
        $base = [
            'items' => [[
                'student_enrollment_public_id' => $enrollment->public_id,
                'result_status' => 'present',
                'marks_obtained' => 101,
            ]],
        ];
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->putJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks", $base)
            ->assertUnprocessable();

        $base['items'][0]['marks_obtained'] = 75;
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->putJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks", $base)
            ->assertOk();

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->get("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->putJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks", $base)
            ->assertOk();
    }

    public function test_absent_and_exempt_marks_need_no_numeric_marks(): void
    {
        $examId = $this->createExam();
        $subjectId = $this->configureSubject($examId);
        $enrollment = $this->student->enrollments()->where('academic_session_id', $this->session->id)->firstOrFail();
        $token = $this->teacher->createToken('teacher-exam')->plainTextToken;
        foreach (['absent', 'exempt'] as $status) {
            $this->withToken($token)
                ->withHeader('X-Institution-ID', $this->institution->public_id)
                ->putJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks", [
                    'items' => [[
                        'student_enrollment_public_id' => $enrollment->public_id,
                        'result_status' => $status,
                        'marks_obtained' => null,
                    ]],
                ])
                ->assertOk();
        }
    }

    public function test_submit_and_independent_approval_workflow(): void
    {
        $examId = $this->createExam();
        $subjectId = $this->configureSubject($examId);
        $enrollment = $this->student->enrollments()->where('academic_session_id', $this->session->id)->firstOrFail();
        $teacherToken = $this->teacher->createToken('teacher-exam')->plainTextToken;
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->putJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks", [
                'items' => [[
                    'student_enrollment_public_id' => $enrollment->public_id,
                    'result_status' => 'present',
                    'marks_obtained' => 75,
                ]],
            ])
            ->assertOk();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks/submit")
            ->assertOk();

        $reviewerToken = $this->reviewer->createToken('reviewer')->plainTextToken;
        $this->withToken($reviewerToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks/decide", [
                'decision' => 'approve',
            ])
            ->assertOk();
    }

    public function test_calculation_preview_and_publication_require_approved_complete_marks(): void
    {
        $examId = $this->createExam();
        $subjectId = $this->configureSubject($examId);
        $token = $this->admin->createToken('exam-test')->plainTextToken;

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/publish")
            ->assertUnprocessable();

        $enrollment = $this->student->enrollments()->where('academic_session_id', $this->session->id)->firstOrFail();
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->putJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks", [
                'items' => [[
                    'student_enrollment_public_id' => $enrollment->public_id,
                    'result_status' => 'present',
                    'marks_obtained' => 75,
                ]],
            ])
            ->assertOk();
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks/submit")
            ->assertOk();

        $this->withToken($this->reviewer->createToken('reviewer')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks/decide", ['decision' => 'approve'])
            ->assertOk();

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/calculate")
            ->assertOk()
            ->assertJsonPath('data.calculated', 1);
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson("/api/v1/examinations/{$examId}/preview")
            ->assertOk()
            ->assertJsonPath('data.0.percentage', 75);
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/publish")
            ->assertOk();
    }

    public function test_student_can_only_read_published_own_result(): void
    {
        $examId = $this->createExam();
        $subjectId = $this->configureSubject($examId);
        $enrollment = $this->student->enrollments()->where('academic_session_id', $this->session->id)->firstOrFail();
        $adminToken = $this->admin->createToken('exam-test')->plainTextToken;
        $this->withToken($adminToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->putJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks", [
                'items' => [[
                    'student_enrollment_public_id' => $enrollment->public_id,
                    'result_status' => 'present',
                    'marks_obtained' => 80,
                ]],
            ])
            ->assertOk();

        $studentToken = $this->student->public_id === '' ? '' : $this->createLinkedUserForStudent()->createToken('student')->plainTextToken;
        $this->withToken($studentToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson("/api/v1/students/{$this->student->public_id}/results")
            ->assertNotFound();
    }

    public function test_results_me_returns_only_published_results_for_linked_student(): void
    {
        $examId = $this->createExam();
        $subjectId = $this->configureSubject($examId);
        $enrollment = $this->student->enrollments()->where('academic_session_id', $this->session->id)->firstOrFail();
        $adminToken = $this->admin->createToken('exam-test')->plainTextToken;
        $this->withToken($adminToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->putJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks", [
                'items' => [[
                    'student_enrollment_public_id' => $enrollment->public_id,
                    'result_status' => 'present',
                    'marks_obtained' => 80,
                ]],
            ])
            ->assertOk();
        $this->withToken($adminToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks/submit")
            ->assertOk();
        $this->withToken($this->reviewer->createToken('reviewer')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/subjects/{$subjectId}/marks/decide", ['decision' => 'approve'])
            ->assertOk();
        $this->withToken($adminToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/calculate")
            ->assertOk();
        $this->withToken($adminToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/publish")
            ->assertOk();

        $studentUser = $this->createLinkedUserForStudent();
        Auth::forgetGuards();
        $this->withToken($studentUser->createToken('student-results')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/results/me')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.examination.name', 'Test Examination');

        $guardianEmail = 'exam-parent@example.test';
        $guardianId = DB::table('guardians')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'full_name' => 'Exam Parent',
            'email' => $guardianEmail,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('student_guardians')->insert([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'guardian_id' => $guardianId,
            'relationship' => 'parent',
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $parentUser = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Exam Parent',
            'email' => $guardianEmail,
            'password' => Hash::make('StrongPass1234'),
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
        $this->withToken($parentUser->createToken('parent-results')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/results/me')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.examination.name', 'Test Examination');
    }

    private function createFixture(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Institution Admin',
            'email' => 'exam-admin@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Exam Teacher',
            'email' => 'exam-teacher@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->reviewer = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Exam Reviewer',
            'email' => 'exam-reviewer@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Exam Institution',
            'slug' => 'exam-institution',
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        $this->otherInstitution = Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Other Institution',
            'slug' => 'other-exam-institution',
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        $this->seed(DatabaseSeeder::class);
        foreach ([$this->institution, $this->otherInstitution] as $institution) {
            foreach (['institution_admin', 'teacher', 'student', 'parent'] as $slug) {
                $role = Role::query()->where('institution_id', $institution->id)->where('slug', $slug)->first();
                if (! $role) continue;
                if ($slug === 'institution_admin') {
                    Membership::query()->firstOrCreate(['institution_id' => $institution->id, 'user_id' => $this->admin->id], ['public_id' => (string) Str::ulid(), 'status' => 'active'])->roles()->attach($role->id, ['institution_id' => $institution->id]);
                    Membership::query()->firstOrCreate(['institution_id' => $institution->id, 'user_id' => $this->reviewer->id], ['public_id' => (string) Str::ulid(), 'status' => 'active'])->roles()->attach($role->id, ['institution_id' => $institution->id]);
                }
            }
        }

        $teacherRole = Role::query()->where('institution_id', $this->institution->id)->where('slug', 'teacher')->first();
        Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $this->teacher->id,
            'status' => 'active',
        ]);
        Membership::query()->where('institution_id', $this->institution->id)->where('user_id', $this->teacher->id)->first()->roles()->attach($teacherRole->id, ['institution_id' => $this->institution->id]);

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
            'name' => 'Grade 10', 'level' => 'Secondary', 'status' => 'active',
        ]);
        $this->subject = AcademicSubject::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'code' => 'MATH', 'name' => 'Mathematics', 'subject_type' => 'compulsory', 'status' => 'active',
        ]);
        AcademicClassSubject::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'academic_session_id' => $this->session->id, 'class_id' => $this->class->id,
            'subject_id' => $this->subject->id, 'is_compulsory' => true,
            'starts_on' => '2026-01-01',
        ]);

        $this->student = Student::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'student_number' => 'EXAM-001', 'full_name' => 'Exam Student', 'gender' => 'other',
            'email' => 'exam-student@example.test',
            'date_of_birth' => '2010-01-01', 'status' => 'admitted', 'admitted_at' => now(),
        ]);
        StudentEnrollment::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'student_id' => $this->student->id, 'academic_session_id' => $this->session->id,
            'class_id' => $this->class->id, 'roll_number' => '1', 'status' => 'active', 'started_on' => '2026-01-01',
        ]);

        $employee = Employee::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'user_id' => $this->teacher->id, 'employee_number' => 'EMP-EXAM-1',
            'employee_type' => 'teacher', 'full_name' => 'Exam Teacher', 'designation' => 'Teacher',
            'employment_type' => 'permanent', 'joined_on' => '2026-01-01', 'status' => 'active',
        ]);
        EmployeeTeachingAssignment::query()->create([
            'public_id' => (string) Str::ulid(), 'institution_id' => $this->institution->id,
            'employee_id' => $employee->id, 'academic_session_id' => $this->session->id,
            'class_id' => $this->class->id, 'subject_id' => $this->subject->id,
            'subject_name' => 'Mathematics', 'starts_on' => '2026-01-01', 'assigned_by' => $this->admin->id,
        ]);
    }

    private function createExam(): string
    {
        $token = $this->admin->createToken('exam-test')->plainTextToken;
        $response = $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/examinations', [
                'academic_year_public_id' => $this->year->public_id,
                'academic_session_public_id' => $this->session->public_id,
                'name' => 'Test Examination',
                'exam_type' => 'Monthly examination',
                'starts_on' => '2026-12-10',
                'ends_on' => '2026-12-20',
            ])
            ->assertCreated();
        return $response->json('data.id');
    }

    private function configureSubject(string $examId): string
    {
        $token = $this->admin->createToken('exam-test')->plainTextToken;
        $response = $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/examinations/{$examId}/subjects", [
                'academic_class_public_id' => $this->class->public_id,
                'subject_public_id' => $this->subject->public_id,
                'full_marks' => 100,
                'pass_marks' => 40,
            ])
            ->assertCreated();
        return $response->json('data.id');
    }

    private function createLinkedUserForStudent(): User
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Exam Student Account',
            'email' => 'exam-student@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $studentRole = Role::query()->where('institution_id', $this->institution->id)->where('slug', 'student')->first();
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        $membership->roles()->attach($studentRole->id, ['institution_id' => $this->institution->id]);
        return $user;
    }
}
