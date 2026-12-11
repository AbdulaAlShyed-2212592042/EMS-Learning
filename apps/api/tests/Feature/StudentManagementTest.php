<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicSection;
use App\Models\AcademicSession;
use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentEnrollment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class StudentManagementTest extends TestCase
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
        [$this->institution, $this->token] = $this->createTenant('Admission School', 'admission-admin@example.test');
        $this->academic = $this->createAcademicStructure($this->institution, $this->token);
    }

    public function test_xlsx_import_and_export_work_with_real_workbook_files(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ems-xlsx-');
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['full_name', 'gender', 'date_of_birth', 'academic_session_id', 'class_id', 'roll_number'],
            ['XLSX Student', 'female', '2012-01-01', $this->academic['session'], $this->academic['class'], '44'],
        ], null, 'A1');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $uploaded = new UploadedFile(
            $path,
            'students.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
        $this->tenantRequest()
            ->post('/api/v1/students/import.xlsx', ['file' => $uploaded])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonCount(0, 'data.errors');

        $this->tenantRequest()
            ->get('/api/v1/students/export.xlsx')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->tenantRequest()
            ->get('/api/v1/students/export.pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertDatabaseHas('students', [
            'institution_id' => $this->institution->id,
            'full_name' => 'XLSX Student',
        ]);
        @unlink($path);
    }

    public function test_admission_approval_search_update_transfer_and_withdraw_preserve_history(): void
    {
        $admission = $this->admitStudent([
            'student_number' => 'STU-2026-001',
            'full_name' => 'Ayesha Rahman',
            'full_name_bn' => 'আয়েশা রহমান',
            'birth_registration_number' => '20001234567890123',
            'guardians' => [[
                'full_name' => 'Karim Rahman',
                'relationship' => 'father',
                'phone' => '+8801700000000',
                'is_primary' => true,
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.full_name_bn', 'আয়েশা রহমান')
            ->assertJsonPath('data.guardians.0.is_primary', true);
        $studentId = $admission->json('data.id');

        $this->tenantRequest()
            ->getJson('/api/v1/students?q=AYESHA&status=pending')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $studentId);
        $this->tenantRequest()
            ->getJson("/api/v1/students/{$studentId}")
            ->assertOk()
            ->assertJsonPath('data.current_enrollment.roll_number', '1')
            ->assertJsonPath('data.guardians.0.full_name', 'Karim Rahman');

        $this->tenantRequest()
            ->patchJson("/api/v1/students/{$studentId}", ['phone' => '+8801800000000'])
            ->assertOk()
            ->assertJsonPath('data.phone', '+8801800000000');
        $this->tenantRequest()
            ->postJson("/api/v1/students/{$studentId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'admitted')
            ->assertJsonPath('data.current_enrollment.status', 'active');

        $this->tenantRequest()
            ->postJson("/api/v1/students/{$studentId}/transfer", [
                'academic_session_id' => $this->academic['session'],
                'class_id' => $this->academic['class_two'],
                'section_id' => $this->academic['section_two'],
                'group_id' => $this->academic['group'],
                'shift_id' => $this->academic['shift'],
                'roll_number' => '8',
                'reason' => 'Approved class reassignment',
            ])
            ->assertOk()
            ->assertJsonPath('data.enrollments.0.roll_number', '8')
            ->assertJsonPath('data.enrollments.0.status', 'active')
            ->assertJsonPath('data.enrollments.1.status', 'transferred');

        $this->tenantRequest()
            ->postJson("/api/v1/students/{$studentId}/withdraw", [
                'reason' => 'Family relocation',
                'effective_date' => now()->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'withdrawn')
            ->assertJsonPath('data.status_history.0.to', 'withdrawn');

        $student = Student::query()->where('public_id', $studentId)->firstOrFail();
        $this->assertSame(2, $student->enrollments()->count());
        $this->assertSame(
            ['pending', 'admitted', 'withdrawn'],
            $student->statusHistory()->reorder('id')->pluck('to_status')->all(),
        );
        $this->assertDatabaseHas('audit_events', ['action' => 'student.admission_submitted']);
        $this->assertDatabaseHas('audit_events', ['action' => 'student.admission_approved']);
        $this->assertDatabaseHas('audit_events', ['action' => 'student.enrollment_transferred']);
        $this->assertDatabaseHas('audit_events', ['action' => 'student.withdrawn']);
    }

    public function test_duplicate_student_number_birth_registration_and_roll_are_rejected(): void
    {
        $this->admitStudent([
            'student_number' => 'STU-DUPLICATE',
            'birth_registration_number' => '20009999999999999',
            'full_name' => 'First Student',
        ])->assertCreated();

        $this->admitStudent([
            'student_number' => 'STU-DUPLICATE',
            'roll_number' => '2',
            'full_name' => 'Second Student',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('student_number');

        $this->admitStudent([
            'student_number' => 'STU-SECOND',
            'birth_registration_number' => '20009999999999999',
            'roll_number' => '2',
            'full_name' => 'Second Student',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('birth_registration_number');

        $this->admitStudent([
            'student_number' => 'STU-THIRD',
            'roll_number' => '1',
            'full_name' => 'Third Student',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('roll_number');

        $this->assertDatabaseCount('students', 1);
    }

    public function test_missing_student_numbers_are_generated_uniquely(): void
    {
        $first = $this->admitStudent(['student_number' => null])->assertCreated();
        $second = $this->admitStudent([
            'student_number' => null,
            'roll_number' => '2',
        ])->assertCreated();

        $firstNumber = $first->json('data.student_number');
        $secondNumber = $second->json('data.student_number');
        $this->assertStringStartsWith('STU-', $firstNumber);
        $this->assertStringStartsWith('STU-', $secondNumber);
        $this->assertNotSame($firstNumber, $secondNumber);
    }

    public function test_assignment_rejects_a_section_from_a_different_class(): void
    {
        $this->admitStudent([
            'student_number' => 'STU-BAD-SECTION',
            'class_id' => $this->academic['class_two'],
            'section_id' => $this->academic['section'],
            'roll_number' => '3',
            'full_name' => 'Invalid Section Student',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('section_id');

        $this->assertDatabaseCount('students', 0);
    }

    public function test_academic_assignment_rejects_a_session_from_another_tenant(): void
    {
        [$otherInstitution] = $this->createTenant('Foreign Academic School', 'foreign-academic@example.test');
        $foreignYear = AcademicYear::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $otherInstitution->id,
            'name' => 'Foreign Year',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
        ]);
        $foreignSession = AcademicSession::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $otherInstitution->id,
            'academic_year_id' => $foreignYear->id,
            'name' => 'Foreign Session',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
        ]);

        $this->admitStudent(['academic_session_id' => $foreignSession->public_id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('academic_session_id');

        $this->assertDatabaseCount('students', 0);
    }

    public function test_rejection_records_reason_and_closes_pending_enrollment(): void
    {
        $admission = $this->admitStudent(['student_number' => 'STU-REJECTED'])->assertCreated();
        $studentId = $admission->json('data.id');

        $this->tenantRequest()
            ->postJson("/api/v1/students/{$studentId}/reject", ['reason' => 'Incomplete admission documents'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.enrollments.0.status', 'rejected')
            ->assertJsonFragment([
                'to' => 'rejected',
                'reason' => 'Incomplete admission documents',
            ]);
    }

    public function test_student_photo_and_documents_are_validated_and_stored_privately(): void
    {
        Storage::fake('private');
        $admission = $this->admitStudent(['student_number' => 'STU-FILES'])->assertCreated();
        $studentId = $admission->json('data.id');

        $photo = UploadedFile::fake()->createWithContent(
            'portrait.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC'),
        );
        $this->tenantRequest()
            ->post("/api/v1/students/{$studentId}/photo", ['photo' => $photo])
            ->assertOk()
            ->assertJsonPath('data.photo_available', true);

        $document = UploadedFile::fake()->createWithContent('birth-certificate.pdf', "%PDF-1.4\nEMS test record\n%%EOF");
        $uploaded = $this->tenantRequest()
            ->post("/api/v1/students/{$studentId}/documents", [
                'category' => 'birth_certificate',
                'document' => $document,
            ])
            ->assertCreated()
            ->assertJsonPath('data.category', 'birth_certificate');
        $documentId = $uploaded->json('data.id');
        $storedDocument = Student::query()
            ->where('public_id', $studentId)
            ->firstOrFail()
            ->documents()
            ->where('public_id', $documentId)
            ->firstOrFail();
        Storage::disk('private')->assertExists($storedDocument->storage_path);

        $this->tenantRequest()
            ->get("/api/v1/students/{$studentId}/documents/{$documentId}/download")
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->tenantRequest()
            ->get("/api/v1/students/{$studentId}/photo")
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $malicious = UploadedFile::fake()->createWithContent('script.php', '<?php echo "unsafe";');
        $this->tenantRequest()
            ->withHeader('Accept', 'application/json')
            ->post("/api/v1/students/{$studentId}/documents", [
                'category' => 'other',
                'document' => $malicious,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document');

        $this->assertCount(2, Storage::disk('private')->allFiles());
        $this->assertDatabaseHas('audit_events', ['action' => 'student.photo_uploaded']);
        $this->assertDatabaseHas('audit_events', ['action' => 'student.document_uploaded']);
    }

    public function test_another_tenant_cannot_read_student_documents_or_photos(): void
    {
        Storage::fake('private');
        $admission = $this->admitStudent(['student_number' => 'STU-PRIVATE-FILES'])->assertCreated();
        $studentId = $admission->json('data.id');
        $photo = UploadedFile::fake()->createWithContent(
            'portrait.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC'),
        );
        $this->tenantRequest()
            ->post('/api/v1/students/'.$studentId.'/photo', ['photo' => $photo])
            ->assertOk();
        $documentId = $this->tenantRequest()
            ->post('/api/v1/students/'.$studentId.'/documents', [
                'category' => 'other',
                'document' => UploadedFile::fake()->createWithContent('record.pdf', "%PDF-1.4\nEMS test record\n%%EOF"),
            ])
            ->assertCreated()
            ->json('data.id');

        [$otherInstitution, $otherToken] = $this->createTenant('Private File School', 'private-files@example.test');
        $foreignTenant = $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id);

        $foreignTenant
            ->getJson("/api/v1/students/{$studentId}/documents")
            ->assertNotFound();
        $foreignTenant
            ->get("/api/v1/students/{$studentId}/documents/{$documentId}/download")
            ->assertNotFound();
        $foreignTenant
            ->get("/api/v1/students/{$studentId}/photo")
            ->assertNotFound();
    }

    public function test_csv_import_reports_invalid_duplicate_rows_and_export_is_formula_safe(): void
    {
        $headers = [
            'student_number',
            'full_name',
            'gender',
            'date_of_birth',
            'academic_session_id',
            'class_id',
            'section_id',
            'group_id',
            'shift_id',
            'roll_number',
            'guardian_name',
            'guardian_relationship',
            'guardian_phone',
        ];
        $row = [
            'STU-CSV-1',
            '=HYPERLINK("https://example.test")',
            'female',
            '2014-03-12',
            $this->academic['session'],
            $this->academic['class'],
            $this->academic['section'],
            $this->academic['group'],
            $this->academic['shift'],
            '11',
            'CSV Guardian',
            'mother',
            '+8801700000001',
        ];
        $csv = implode(',', $headers)."\n"
            .implode(',', array_map(static fn (string $value): string => '"'.str_replace('"', '""', $value).'"', $row))."\n"
            .implode(',', array_map(static fn (string $value): string => '"'.str_replace('"', '""', $value).'"', $row))."\n";
        $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

        $this->tenantRequest()
            ->post('/api/v1/students/import.csv', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.errors.0.row', 3);

        $export = $this->tenantRequest()->get('/api/v1/students/export.csv');
        $export->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString("'=HYPERLINK", $export->streamedContent());
        $this->assertDatabaseHas('audit_events', ['action' => 'student.bulk_import_completed']);
        $this->assertDatabaseHas('audit_events', ['action' => 'student.exported']);
    }

    public function test_other_tenants_and_unprivileged_roles_cannot_access_student_records(): void
    {
        $admission = $this->admitStudent(['student_number' => 'STU-PRIVATE'])->assertCreated();
        $studentId = $admission->json('data.id');
        [$otherInstitution, $otherToken] = $this->createTenant('Other School', 'other-admin@example.test');

        $this->withToken($this->token)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson("/api/v1/students/{$studentId}")
            ->assertNotFound();

        $teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Unprivileged Teacher',
            'email' => 'limited-teacher@example.test',
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $teacher->id,
            'status' => 'active',
        ]);
        $teacherRole = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', 'teacher')
            ->firstOrFail();
        $membership->roles()->attach($teacherRole, ['institution_id' => $this->institution->id]);
        Auth::forgetGuards();

        $teacherToken = $teacher->createToken('test')->plainTextToken;
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/students')
            ->assertForbidden();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/students', [
                'full_name' => 'Unauthorized Admission',
                'gender' => 'female',
                'date_of_birth' => '2013-04-15',
                'academic_session_id' => $this->academic['session'],
                'class_id' => $this->academic['class'],
                'section_id' => $this->academic['section'],
                'roll_number' => '91',
            ])
            ->assertForbidden();

        $this->assertNotSame('', $otherToken);
    }

    public function test_promotion_preserves_enrollment_history_and_failed_students_must_repeat(): void
    {
        $targetSession = $this->createFutureSession();
        $admission = $this->admitStudent(['student_number' => 'STU-PROMOTION'])->assertCreated();
        $studentId = $admission->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/approve")->assertOk();

        $this->tenantRequest()
            ->postJson("/api/v1/students/{$studentId}/promote", [
                'academic_session_id' => $targetSession,
                'class_id' => $this->academic['class_two'],
                'section_id' => $this->academic['section_two'],
                'group_id' => $this->academic['group'],
                'shift_id' => $this->academic['shift'],
                'roll_number' => '5',
                'decision' => 'promoted',
                'academic_result' => 'passed',
                'reason' => 'Passed annual assessment',
            ])
            ->assertCreated()
            ->assertJsonPath('data.decision', 'promoted')
            ->assertJsonPath('data.academic_result', 'passed');

        $student = Student::query()->where('public_id', $studentId)->firstOrFail();
        $this->assertSame(2, $student->enrollments()->count());
        $this->assertSame(
            ['promoted', 'active'],
            $student->enrollments()->reorder('id')->pluck('status')->all(),
        );
        $this->tenantRequest()
            ->getJson("/api/v1/students/{$studentId}/academic-history")
            ->assertOk()
            ->assertJsonPath('data.decisions.0.decision', 'promoted')
            ->assertJsonPath('data.enrollments.1.status', 'promoted');
        $this->assertDatabaseHas('audit_events', ['action' => 'student.academic_decision_recorded']);

        $failedAdmission = $this->admitStudent([
            'student_number' => 'STU-REPEAT',
            'roll_number' => '2',
        ])->assertCreated();
        $failedStudentId = $failedAdmission->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$failedStudentId}/approve")->assertOk();
        $failedResult = [
            'academic_session_id' => $targetSession,
            'class_id' => $this->academic['class'],
            'section_id' => $this->academic['section'],
            'group_id' => $this->academic['group'],
            'shift_id' => $this->academic['shift'],
            'roll_number' => '3',
            'decision' => 'promoted',
            'academic_result' => 'failed',
            'reason' => 'Annual assessment review',
            'failed_subjects' => [[
                'subject_name' => 'Mathematics',
                'assessment_name' => 'Annual examination',
                'marks_obtained' => 28,
                'marks_total' => 100,
            ]],
        ];
        $this->tenantRequest()
            ->postJson("/api/v1/students/{$failedStudentId}/promote", $failedResult)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('decision');

        $failedResult['decision'] = 'repeated';
        $this->tenantRequest()
            ->postJson("/api/v1/students/{$failedStudentId}/promote", $failedResult)
            ->assertCreated()
            ->assertJsonPath('data.decision', 'repeated')
            ->assertJsonPath('data.failed_subjects.0.subject_name', 'Mathematics');
        $this->assertDatabaseHas('student_failed_subjects', [
            'subject_name' => 'Mathematics',
            'assessment_name' => 'Annual examination',
        ]);
    }

    public function test_bulk_promotion_rolls_back_every_student_if_any_student_is_ineligible(): void
    {
        $targetSession = $this->createFutureSession();
        $firstId = $this->admitStudent([
            'student_number' => 'STU-BULK-1',
            'roll_number' => '11',
        ])->assertCreated()->json('data.id');
        $secondId = $this->admitStudent([
            'student_number' => 'STU-BULK-2',
            'roll_number' => '12',
        ])->assertCreated()->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$firstId}/approve")->assertOk();

        $item = [
            'academic_session_id' => $targetSession,
            'class_id' => $this->academic['class_two'],
            'section_id' => $this->academic['section_two'],
            'roll_number' => '13',
            'decision' => 'promoted',
            'academic_result' => 'passed',
            'reason' => 'Bulk promotion review',
        ];
        $response = $this->tenantRequest()->postJson('/api/v1/students/promotions/bulk', [
            'items' => [
                ['student_id' => $firstId, ...$item],
                ['student_id' => $secondId, ...$item],
            ],
        ]);
        $response->assertStatus(409);

        $this->assertDatabaseCount('student_academic_decisions', 0);
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => Student::query()->where('public_id', $firstId)->value('id'),
            'academic_session_id' => AcademicSession::query()->where('public_id', $this->academic['session'])->value('id'),
            'status' => 'active',
        ]);
        $this->assertDatabaseMissing('student_enrollments', [
            'student_id' => Student::query()->where('public_id', $firstId)->value('id'),
            'academic_session_id' => AcademicSession::query()->where('public_id', $targetSession)->value('id'),
        ]);
    }

    public function test_bulk_promotion_commits_all_valid_students(): void
    {
        $targetSession = $this->createFutureSession();
        $firstId = $this->admitStudent([
            'student_number' => 'STU-BULK-VALID-1',
            'roll_number' => '21',
        ])->assertCreated()->json('data.id');
        $secondId = $this->admitStudent([
            'student_number' => 'STU-BULK-VALID-2',
            'roll_number' => '22',
        ])->assertCreated()->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$firstId}/approve")->assertOk();
        $this->tenantRequest()->postJson("/api/v1/students/{$secondId}/approve")->assertOk();

        $item = [
            'academic_session_id' => $targetSession,
            'class_id' => $this->academic['class_two'],
            'section_id' => $this->academic['section_two'],
            'roll_number' => '23',
            'decision' => 'promoted',
            'academic_result' => 'passed',
            'reason' => 'Bulk promotion approved',
        ];
        $this->tenantRequest()->postJson('/api/v1/students/promotions/bulk', [
            'items' => [
                ['student_id' => $firstId, ...$item],
                ['student_id' => $secondId, ...array_replace($item, ['roll_number' => '24'])],
            ],
        ])->assertCreated()
            ->assertJsonPath('meta.processed', 2)
            ->assertJsonCount(2, 'data');

        $this->assertDatabaseCount('student_academic_decisions', 2);
        foreach ([$firstId, $secondId] as $studentId) {
            $student = Student::query()->where('public_id', $studentId)->firstOrFail();
            $this->assertSame(2, $student->enrollments()->count());
            $this->assertSame(1, $student->enrollments()->where('status', 'active')->count());
        }
    }

    public function test_promotion_rejects_a_student_already_active_in_the_target_session(): void
    {
        $targetSessionPublicId = $this->createFutureSession();
        $studentId = $this->admitStudent(['student_number' => 'STU-DUPLICATE-SESSION'])
            ->assertCreated()->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/approve")->assertOk();

        $student = Student::query()->where('public_id', $studentId)->firstOrFail();
        $session = AcademicSession::query()->where('public_id', $targetSessionPublicId)->firstOrFail();
        StudentEnrollment::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'academic_session_id' => $session->id,
            'class_id' => AcademicClass::query()
                ->where('public_id', $this->academic['class_two'])
                ->value('id'),
            'section_id' => AcademicSection::query()
                ->where('public_id', $this->academic['section_two'])
                ->value('id'),
            'roll_number' => '31',
            'status' => 'active',
            'started_on' => $session->starts_on,
        ]);

        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/promote", [
            'academic_session_id' => $targetSessionPublicId,
            'class_id' => $this->academic['class_two'],
            'section_id' => $this->academic['section_two'],
            'roll_number' => '32',
            'decision' => 'promoted',
            'academic_result' => 'passed',
            'reason' => 'Duplicate session guard',
        ])->assertStatus(409);

        $this->assertDatabaseCount('student_academic_decisions', 0);
        $this->assertSame(2, $student->enrollments()->count());
    }

    public function test_withdrawn_student_can_be_readmitted_without_losing_history(): void
    {
        $studentId = $this->admitStudent(['student_number' => 'STU-READMIT'])
            ->assertCreated()
            ->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/approve")->assertOk();
        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/withdraw", [
            'reason' => 'Family relocation',
            'effective_date' => now()->toDateString(),
        ])->assertOk();

        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/readmit", [
            'academic_session_id' => $this->academic['session'],
            'class_id' => $this->academic['class'],
            'section_id' => $this->academic['section'],
            'group_id' => $this->academic['group'],
            'shift_id' => $this->academic['shift'],
            'roll_number' => '14',
            'reason' => 'Family returned to the area',
        ])->assertOk()
            ->assertJsonPath('data.status', 'admitted')
            ->assertJsonPath('data.withdrawn_at', null)
            ->assertJsonPath('data.status_history.0.to', 'admitted');

        $student = Student::query()->where('public_id', $studentId)->firstOrFail();
        $this->assertSame(2, $student->enrollments()->count());
        $this->assertSame(1, $student->enrollments()->where('status', 'active')->count());
        $this->assertSame(
            ['pending', 'admitted', 'withdrawn', 'admitted'],
            $student->statusHistory()->reorder('id')->pluck('to_status')->all(),
        );
        $this->assertDatabaseHas('audit_events', ['action' => 'student.readmitted']);
    }

    public function test_previous_school_scholarship_approval_and_minimal_id_card_are_tenant_scoped(): void
    {
        Storage::fake('private');
        $studentId = $this->admitStudent(['student_number' => 'STU-RECORDS'])
            ->assertCreated()
            ->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/approve")->assertOk();

        $documentId = $this->tenantRequest()->post("/api/v1/students/{$studentId}/documents", [
            'document' => UploadedFile::fake()->createWithContent('previous-record.pdf', '%PDF-1.4 test'),
            'category' => 'previous_academic_record',
        ])->assertCreated()->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/previous-schools", [
            'institution_name' => 'Previous School',
            'class_name' => 'Class 4',
            'academic_year' => '2025',
            'examination_name' => 'Annual examination',
            'result' => 'Passed',
            'document_id' => $documentId,
        ])->assertCreated()
            ->assertJsonPath('data.institution_name', 'Previous School')
            ->assertJsonPath('data.document.id', $documentId);

        $otherStudentId = $this->admitStudent([
            'student_number' => 'STU-OTHER-DOCUMENT',
            'roll_number' => '2',
        ])->assertCreated()->json('data.id');
        $otherDocumentId = $this->tenantRequest()->post("/api/v1/students/{$otherStudentId}/documents", [
            'document' => UploadedFile::fake()->createWithContent('other-record.pdf', '%PDF-1.4 other'),
            'category' => 'previous_academic_record',
        ])->assertCreated()->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/previous-schools", [
            'institution_name' => 'Foreign document school',
            'class_name' => 'Class 4',
            'document_id' => $otherDocumentId,
        ])->assertUnprocessable()->assertJsonValidationErrors('document_id');

        $scholarship = $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/scholarships", [
            'academic_session_id' => $this->academic['session'],
            'name' => 'Merit award',
            'type' => 'merit',
            'amount_minor' => 150000,
            'currency' => 'BDT',
            'effective_from' => '2026-01-01',
            'expires_on' => '2027-12-31',
            'reason' => 'High entrance assessment score',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending');
        $scholarshipId = $scholarship->json('data.id');
        $this->tenantRequest()
            ->postJson("/api/v1/students/{$studentId}/scholarships/{$scholarshipId}/approve", [
                'reason' => 'Verified by the academic committee',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $rejectedScholarship = $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/scholarships", [
            'academic_session_id' => $this->academic['session'],
            'name' => 'Need-based award',
            'type' => 'need_based',
            'percentage' => 20,
            'effective_from' => '2026-01-01',
            'reason' => 'Application reviewed',
        ])->assertCreated()->json('data.id');
        $this->tenantRequest()
            ->postJson("/api/v1/students/{$studentId}/scholarships/{$rejectedScholarship}/reject", [
                'reason' => 'Eligibility criteria not met',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->tenantRequest()
            ->getJson("/api/v1/students/{$studentId}/academic-history")
            ->assertOk()
            ->assertJsonPath('data.previous_schools.0.institution_name', 'Previous School')
            ->assertJsonPath('data.scholarships.0.status', 'rejected')
            ->assertJsonPath('data.scholarships.1.status', 'approved');
        $this->assertDatabaseHas('student_previous_school_records', [
            'institution_id' => $this->institution->id,
            'document_id' => StudentDocument::query()
                ->where('public_id', $documentId)
                ->value('id'),
        ]);
        $this->tenantRequest()
            ->getJson("/api/v1/students/{$studentId}/id-card")
            ->assertOk()
            ->assertJsonPath('data.student.student_number', 'STU-RECORDS')
            ->assertJsonPath('data.institution.name', $this->institution->name)
            ->assertJsonPath('data.institution.logo_available', false)
            ->assertJsonPath('data.institution.logo_url', null)
            ->assertJsonPath('data.institution.id_card_theme', 'emerald')
            ->assertJsonPath('data.institution.id_card_footer', null)
            ->assertJsonPath('data.institution.id_card_layout', 'landscape')
            ->assertJsonMissingPath('data.student.date_of_birth')
            ->assertJsonMissingPath('data.student.address');

        InstitutionSetting::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'locale' => 'en',
            'date_format' => 'd-m-Y',
            'timezone' => 'Asia/Dhaka',
            'currency' => 'BDT',
            'id_card_theme' => 'blue',
            'id_card_footer' => 'Valid for the current academic year',
            'id_card_layout' => 'portrait',
        ]);
        $logoPath = 'institutions/'.$this->institution->public_id.'/branding/logo.png';
        Storage::disk('private')->put($logoPath, 'test-logo');
        $this->institution->forceFill([
            'logo_path' => $logoPath,
            'logo_mime_type' => 'image/png',
        ])->save();
        $this->tenantRequest()
            ->getJson("/api/v1/students/{$studentId}/id-card")
            ->assertOk()
            ->assertJsonPath('data.institution.logo_available', true)
            ->assertJsonPath('data.institution.logo_url', '/api/v1/institution/logo')
            ->assertJsonPath('data.institution.id_card_theme', 'blue')
            ->assertJsonPath('data.institution.id_card_footer', 'Valid for the current academic year')
            ->assertJsonPath('data.institution.id_card_layout', 'portrait');

        $this->assertDatabaseHas('audit_events', ['action' => 'student.scholarship_created']);
        $this->assertDatabaseHas('audit_events', ['action' => 'student.scholarship_approved']);

        [$otherInstitution, $otherToken] = $this->createTenant('Other Records School', 'other-records@example.test');
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson("/api/v1/students/{$studentId}/academic-history")
            ->assertNotFound();
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson("/api/v1/students/{$studentId}/id-card")
            ->assertNotFound();
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson("/api/v1/students/{$studentId}/scholarships")
            ->assertNotFound();
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson("/api/v1/students/{$studentId}/previous-schools")
            ->assertNotFound();
    }

    public function test_student_progression_and_scholarship_approval_require_explicit_permissions(): void
    {
        $studentId = $this->admitStudent(['student_number' => 'STU-PERMISSIONS'])
            ->assertCreated()
            ->json('data.id');
        $scholarship = $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/scholarships", [
            'academic_session_id' => $this->academic['session'],
            'name' => 'Pending award',
            'type' => 'need_based',
            'percentage' => 25,
            'effective_from' => '2026-01-01',
            'reason' => 'Application under review',
        ])->assertCreated();
        $scholarshipId = $scholarship->json('data.id');
        [$limitedUser, $membership, $tenantToken] = $this->createLimitedTeacher();

        $this->withToken($tenantToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/students/{$studentId}/promote", [])
            ->assertForbidden();
        $this->withToken($tenantToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/students/{$studentId}/scholarships", [])
            ->assertForbidden();
        $this->withToken($tenantToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/students/{$studentId}/scholarships/{$scholarshipId}/approve", [
                'reason' => 'Unauthorized decision',
            ])
            ->assertForbidden();
        $this->withToken($tenantToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson("/api/v1/students/{$studentId}/id-card")
            ->assertForbidden();
        foreach (['transfer', 'withdraw', 'readmit'] as $action) {
            $this->withToken($tenantToken)
                ->withHeader('X-Institution-ID', $this->institution->public_id)
                ->postJson("/api/v1/students/{$studentId}/{$action}", [])
                ->assertForbidden();
        }
        $this->assertNotNull($membership);
        $this->assertNotNull($limitedUser);
    }

    public function test_cross_institution_transfer_requires_source_and_destination_approval(): void
    {
        $studentId = $this->admitStudent([
            'student_number' => 'STU-CROSS-TRANSFER',
            'roll_number' => '61',
            'guardians' => [[
                'full_name' => 'Transfer Guardian',
                'relationship' => 'mother',
                'phone' => '+8801700000061',
                'email' => 'guardian-transfer@example.test',
                'is_primary' => true,
            ]],
        ])->assertCreated()->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/approve")->assertOk();

        [$destination, $destinationToken] = $this->createTenant(
            'Transfer Destination School',
            'transfer-destination@example.test',
        );
        Auth::forgetGuards();
        $destinationAcademic = $this->createAcademicStructure($destination, $destinationToken);
        Auth::forgetGuards();
        $transferId = $this->tenantRequest()
            ->postJson("/api/v1/students/{$studentId}/cross-institution-transfers", [
                'destination_institution_id' => $destination->public_id,
                'consentor_name' => 'Transfer Guardian',
                'consented_at' => now()->toDateString(),
                'reason' => 'Family relocation',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'awaiting_source_approval')
            ->assertJsonPath('data.request_reason', 'Family relocation')
            ->assertJsonPath('data.snapshot.student.full_name', 'Test Student')
            ->assertJsonPath('data.snapshot.guardians.0.full_name', 'Transfer Guardian')
            ->assertJsonPath('data.snapshot.source_academic.institution_name', $this->institution->name)
            ->assertJsonMissingPath('data.snapshot.documents')
            ->assertJsonMissingPath('data.snapshot.attendance')
            ->assertJsonMissingPath('data.snapshot.fees')
            ->assertJsonMissingPath('data.snapshot.medical')
            ->json('data.id');
        $this->assertNotNull(DB::table('student_institution_transfers')
            ->where('public_id', $transferId)
            ->value('consent_attested_by'));

        Auth::forgetGuards();
        $this->withToken($destinationToken)
            ->withHeader('X-Institution-ID', $destination->public_id)
            ->getJson('/api/v1/student-transfers')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        Auth::forgetGuards();
        $this->tenantRequest()
            ->postJson("/api/v1/student-transfers/{$transferId}/source-approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'awaiting_destination_approval');

        Auth::forgetGuards();
        $this->withToken($destinationToken)
            ->withHeader('X-Institution-ID', $destination->public_id)
            ->getJson('/api/v1/student-transfers')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'awaiting_destination_approval')
            ->assertJsonPath('data.0.snapshot.student.full_name', 'Test Student');

        $destinationStudentId = $this->withToken($destinationToken)
            ->withHeader('X-Institution-ID', $destination->public_id)
            ->postJson("/api/v1/student-transfers/{$transferId}/destination-decision", [
                'decision' => 'accept',
                'reason' => 'Transfer documents reviewed',
                'academic_session_id' => $destinationAcademic['session'],
                'class_id' => $destinationAcademic['class'],
                'section_id' => $destinationAcademic['section'],
                'roll_number' => '62',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->json('data.destination_student_id');

        $this->withToken($destinationToken)
            ->withHeader('X-Institution-ID', $destination->public_id)
            ->getJson("/api/v1/students/{$destinationStudentId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'admitted')
            ->assertJsonPath('data.full_name', 'Test Student')
            ->assertJsonCount(1, 'data.guardians');
        $this->withToken($destinationToken)
            ->withHeader('X-Institution-ID', $destination->public_id)
            ->getJson("/api/v1/students/{$destinationStudentId}/academic-history")
            ->assertOk()
            ->assertJsonPath('data.previous_schools.0.institution_name', $this->institution->name)
            ->assertJsonPath('data.previous_schools.0.class_name', 'Class 5');

        Auth::forgetGuards();
        $this->tenantRequest()
            ->getJson("/api/v1/students/{$studentId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'withdrawn')
            ->assertJsonPath('data.enrollments.0.status', 'withdrawn');
        $this->assertDatabaseHas('student_institution_transfers', [
            'source_institution_id' => $this->institution->id,
            'destination_institution_id' => $destination->id,
            'status' => 'accepted',
        ]);
        $this->assertDatabaseHas('audit_events', ['action' => 'student.cross_institution_transfer_accepted']);

        [$otherInstitution, $otherToken] = $this->createTenant(
            'Unrelated Transfer School',
            'unrelated-transfer@example.test',
        );
        Auth::forgetGuards();
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->getJson('/api/v1/student-transfers')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->withToken($otherToken)
            ->withHeader('X-Institution-ID', $otherInstitution->public_id)
            ->postJson("/api/v1/student-transfers/{$transferId}/destination-decision", [
                'decision' => 'reject',
                'reason' => 'Unauthorized institution',
            ])
            ->assertNotFound();
    }

    public function test_rejected_cross_institution_transfer_leaves_source_student_unchanged(): void
    {
        $studentId = $this->admitStudent([
            'student_number' => 'STU-CROSS-REJECT',
            'roll_number' => '63',
        ])->assertCreated()->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$studentId}/approve")->assertOk();
        [$destination, $destinationToken] = $this->createTenant(
            'Rejecting Destination School',
            'rejecting-destination@example.test',
        );

        $transferId = $this->tenantRequest()
            ->postJson("/api/v1/students/{$studentId}/cross-institution-transfers", [
                'destination_institution_id' => $destination->public_id,
                'consentor_name' => 'Guardian',
                'consented_at' => now()->toDateString(),
                'reason' => 'Family relocation',
            ])
            ->assertCreated()
            ->json('data.id');
        $this->tenantRequest()
            ->postJson("/api/v1/student-transfers/{$transferId}/source-approve")
            ->assertOk();

        Auth::forgetGuards();
        $this->withToken($destinationToken)
            ->withHeader('X-Institution-ID', $destination->public_id)
            ->postJson("/api/v1/student-transfers/{$transferId}/destination-decision", [
                'decision' => 'reject',
                'reason' => 'Destination capacity unavailable',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        Auth::forgetGuards();
        $this->tenantRequest()
            ->getJson("/api/v1/students/{$studentId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'admitted');
        $this->assertDatabaseHas('student_institution_transfers', [
            'public_id' => $transferId,
            'status' => 'rejected',
            'destination_student_id' => null,
        ]);
    }

    public function test_database_prevents_cross_tenant_student_enrollments(): void
    {
        $student = $this->admitStudent(['student_number' => 'STU-DB-TEST'])->assertCreated();
        [$otherInstitution, $otherToken] = $this->createTenant('Second Schema School', 'schema-other@example.test');
        $foreignYear = AcademicYear::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $otherInstitution->id,
            'name' => 'Foreign Year',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
        ]);
        $foreignSession = AcademicSession::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $otherInstitution->id,
            'academic_year_id' => $foreignYear->id,
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
        ]);
        $foreignClass = AcademicClass::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $otherInstitution->id,
            'name' => 'Class 1',
        ]);
        $studentModel = Student::query()->where('public_id', $student->json('data.id'))->firstOrFail();

        $this->expectException(QueryException::class);
        DB::table('student_enrollments')->insert([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'student_id' => $studentModel->id,
            'academic_session_id' => $foreignSession->id,
            'class_id' => $foreignClass->id,
            'roll_number' => '99',
            'status' => 'pending',
            'started_on' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function admitStudent(array $overrides = [])
    {
        $data = [
            'full_name' => 'Test Student',
            'gender' => 'female',
            'date_of_birth' => '2013-04-15',
            'academic_session_id' => $this->academic['session'],
            'class_id' => $this->academic['class'],
            'section_id' => $this->academic['section'],
            'group_id' => $this->academic['group'],
            'shift_id' => $this->academic['shift'],
            'roll_number' => '1',
        ];

        return $this->tenantRequest()->postJson('/api/v1/students', array_replace($data, $overrides));
    }

    private function createFutureSession(): string
    {
        return $this->tenantRequest()
            ->postJson('/api/v1/academic-sessions', [
                'name' => '2028',
                'starts_on' => '2028-01-01',
                'ends_on' => '2028-12-31',
                'status' => 'active',
            ])->assertCreated()->json('data.id');
    }

    private function createLimitedTeacher(): array
    {
        $teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Progression Restricted Teacher',
            'email' => 'progression-restricted@example.test',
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

        return [$teacher, $membership, $teacher->createToken('restricted-test')->plainTextToken];
    }

    private function createAcademicStructure(Institution $institution, string $token): array
    {
        $session = $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson('/api/v1/academic-sessions', [
                'name' => '2026-2027',
                'starts_on' => '2026-01-01',
                'ends_on' => '2027-12-31',
                'status' => 'active',
            ])->assertCreated()->json('data.id');
        $class = $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson('/api/v1/academic-classes', ['name' => 'Class 5', 'level' => 'Primary'])
            ->assertCreated()->json('data.id');
        $section = $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson("/api/v1/academic-classes/{$class}/sections", ['name' => 'A'])
            ->assertCreated()->json('data.id');
        $classTwo = $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson('/api/v1/academic-classes', ['name' => 'Class 6', 'level' => 'Primary'])
            ->assertCreated()->json('data.id');
        $sectionTwo = $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson("/api/v1/academic-classes/{$classTwo}/sections", ['name' => 'A'])
            ->assertCreated()->json('data.id');
        $group = $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson('/api/v1/academic-groups', ['name' => 'Science'])
            ->assertCreated()->json('data.id');
        $shift = $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson('/api/v1/academic-shifts', ['name' => 'Morning'])
            ->assertCreated()->json('data.id');

        return compact('session', 'class', 'section', 'classTwo', 'sectionTwo', 'group', 'shift') + [
            'class_two' => $classTwo,
            'section_two' => $sectionTwo,
        ];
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

        return [$institution, $user->createToken('student-test')->plainTextToken];
    }

    private function tenantRequest()
    {
        return $this->withToken($this->token)
            ->withHeader('X-Institution-ID', $this->institution->public_id);
    }
}
