<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\StudentCertificateTemplate;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class StudentCertificateManagementTest extends TestCase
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

    public function test_certificate_template_issue_snapshot_pdf_and_unique_number_are_preserved(): void
    {
        $template = $this->tenantRequest()->postJson('/api/v1/certificates/templates', [
            'certificate_type' => 'testimonial',
            'name' => 'Student testimonial',
            'content' => 'This confirms {{student_name}} ({{student_number}}). {{custom_text}}',
        ])->assertCreated()->json('data');
        $this->assertSame(26, strlen($template['public_id']));
        $this->assertDatabaseHas('audit_events', ['action' => 'certificate.template.created']);

        $issued = $this->tenantRequest()->postJson('/api/v1/certificates/issue', [
            'student_public_id' => $this->student->public_id,
            'template_public_id' => $template['public_id'],
            'certificate_number' => 'CERT-2026-001',
            'issued_on' => today()->toDateString(),
            'custom_text' => 'Completed the academic year.',
        ])->assertCreated()->json('data');
        $this->assertSame('issued', $issued['status']);
        $this->assertSame(
            'This confirms Certificate Student ('.$this->student->student_number.'). Completed the academic year.',
            $issued['snapshot']['content'],
        );
        $this->assertDatabaseHas('audit_events', ['action' => 'certificate.issued']);

        $this->tenantRequest()->patchJson('/api/v1/certificates/templates/'.$template['public_id'], [
            'name' => 'Updated testimonial',
            'content' => 'Changed after issuance',
        ])->assertOk();
        $this->student->update(['full_name' => 'Updated Student Name']);
        $this->tenantRequest()->postJson('/api/v1/certificates/issue', [
            'student_public_id' => $this->student->public_id,
            'template_public_id' => $template['public_id'],
            'certificate_number' => 'cert-2026-001',
            'issued_on' => today()->toDateString(),
        ])->assertConflict();

        $this->tenantRequest()->getJson('/api/v1/certificates')->assertOk()
            ->assertJsonPath('data.0.snapshot.template_name', 'Student testimonial')
            ->assertJsonPath('data.0.snapshot.student_name', 'Certificate Student')
            ->assertJsonPath('data.0.snapshot.content', $issued['snapshot']['content']);
        $this->tenantRequest()->get('/api/v1/certificates/'.$issued['public_id'].'/pdf')
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertDatabaseHas('audit_events', ['action' => 'certificate.printed']);
    }

    public function test_cross_tenant_students_and_templates_are_hidden_and_certificate_access_is_permission_checked(): void
    {
        $foreignStudent = $this->createStudent($this->otherInstitution, 'Foreign Student');
        $foreignTemplate = StudentCertificateTemplate::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'certificate_type' => 'transfer',
            'name' => 'Foreign template',
            'content' => 'Foreign template content',
            'status' => 'active',
        ]);
        $foreignCertificate = StudentCertificate::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'student_id' => $foreignStudent->id,
            'template_id' => $foreignTemplate->id,
            'certificate_number' => 'FOREIGN-CERTIFICATE-001',
            'certificate_type' => 'transfer',
            'issued_on' => today()->toDateString(),
            'snapshot' => ['certificate_number' => 'FOREIGN-CERTIFICATE-001', 'content' => 'Foreign record'],
            'status' => 'issued',
        ]);
        $localTemplate = $this->tenantRequest()->postJson('/api/v1/certificates/templates', [
            'certificate_type' => 'transfer',
            'name' => 'Transfer certificate',
            'content' => 'For {{student_name}}',
        ])->assertCreated()->json('data');

        $this->tenantRequest()->getJson('/api/v1/certificates/students')->assertOk()
            ->assertJsonMissing(['public_id' => $foreignStudent->public_id]);
        $this->tenantRequest()->getJson('/api/v1/certificates/templates')->assertOk()
            ->assertJsonMissing(['public_id' => $foreignTemplate->public_id]);
        $this->tenantRequest()->getJson('/api/v1/certificates')->assertOk()
            ->assertJsonMissing(['public_id' => $foreignCertificate->public_id]);
        $this->tenantRequest()->get('/api/v1/certificates/'.$foreignCertificate->public_id.'/pdf')->assertNotFound();
        $this->tenantRequest()->postJson('/api/v1/certificates/'.$foreignCertificate->public_id.'/revoke', [
            'reason' => 'Cross-tenant access attempt.',
        ])->assertNotFound();
        $this->tenantRequest()->postJson('/api/v1/certificates/issue', [
            'student_public_id' => $foreignStudent->public_id,
            'template_public_id' => $localTemplate['public_id'],
            'certificate_number' => 'CERT-FOREIGN-STUDENT',
            'issued_on' => today()->toDateString(),
        ])->assertNotFound();
        $this->tenantRequest()->postJson('/api/v1/certificates/issue', [
            'student_public_id' => $this->student->public_id,
            'template_public_id' => $foreignTemplate->public_id,
            'certificate_number' => 'CERT-FOREIGN-TEMPLATE',
            'issued_on' => today()->toDateString(),
        ])->assertNotFound();
        $pendingStudent = $this->createStudent($this->institution, 'Pending Certificate Student', 'pending');
        $this->tenantRequest()->postJson('/api/v1/certificates/issue', [
            'student_public_id' => $pendingStudent->public_id,
            'template_public_id' => $localTemplate['public_id'],
            'certificate_number' => 'CERT-PENDING-STUDENT',
            'issued_on' => today()->toDateString(),
        ])->assertUnprocessable();

        $teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Certificate Reader',
            'email' => 'certificate-reader@example.test',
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
            'name' => 'No Certificate Access',
            'slug' => 'no-certificate-access',
            'is_system' => false,
            'created_by' => $this->admin->id,
        ]);
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        app('auth')->forgetGuards();
        $this->withToken($teacher->createToken('certificate-reader')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/certificates')->assertForbidden();
    }

    public function test_revocation_is_audited_and_issued_snapshot_cannot_be_updated(): void
    {
        $template = $this->tenantRequest()->postJson('/api/v1/certificates/templates', [
            'certificate_type' => 'character',
            'name' => 'Character certificate',
            'content' => 'Character statement for {{student_name}}.',
        ])->assertCreated()->json('data');
        $issued = $this->tenantRequest()->postJson('/api/v1/certificates/issue', [
            'student_public_id' => $this->student->public_id,
            'template_public_id' => $template['public_id'],
            'certificate_number' => 'CERT-REVOKE-001',
            'issued_on' => today()->toDateString(),
        ])->assertCreated()->json('data');
        $snapshot = $issued['snapshot'];

        $this->tenantRequest()->postJson('/api/v1/certificates/'.$issued['public_id'].'/revoke', [
            'reason' => 'Issued with an incorrect date.',
        ])->assertOk()->assertJsonPath('data.status', 'revoked')
            ->assertJsonPath('data.snapshot.content', $snapshot['content']);
        $this->tenantRequest()->postJson('/api/v1/certificates/'.$issued['public_id'].'/revoke', [
            'reason' => 'Second revocation attempt.',
        ])->assertConflict();
        $this->assertDatabaseHas('audit_events', ['action' => 'certificate.revoked']);
        $certificate = StudentCertificate::query()->where('public_id', $issued['public_id'])->firstOrFail();
        $this->assertSame($snapshot['content'], $certificate->snapshot['content']);
        $this->assertSame($snapshot['template_name'], $certificate->snapshot['template_name']);

        try {
            DB::table('student_certificates')->where('id', $certificate->id)
                ->update(['snapshot' => json_encode(['content' => 'tampered'])]);
            $this->fail('The database must reject issued certificate snapshot updates.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    public function test_issued_certificate_cannot_be_deleted(): void
    {
        $template = $this->tenantRequest()->postJson('/api/v1/certificates/templates', [
            'certificate_type' => 'custom',
            'name' => 'Custom certificate',
            'content' => 'Issued to {{student_name}}.',
        ])->assertCreated()->json('data');
        $issued = $this->tenantRequest()->postJson('/api/v1/certificates/issue', [
            'student_public_id' => $this->student->public_id,
            'template_public_id' => $template['public_id'],
            'certificate_number' => 'CERT-DELETE-001',
            'issued_on' => today()->toDateString(),
        ])->assertCreated()->json('data');
        $certificate = StudentCertificate::query()->where('public_id', $issued['public_id'])->firstOrFail();

        try {
            DB::table('student_certificates')->where('id', $certificate->id)->delete();
            $this->fail('The database must reject issued certificate deletion.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function createFixtures(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Certificate Admin',
            'email' => 'certificate-admin@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = $this->createInstitution('Certificate Institution', 'certificate-institution');
        $this->otherInstitution = $this->createInstitution('Other Certificate Institution', 'other-certificate');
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
        $this->token = $this->admin->createToken('certificate-admin')->plainTextToken;
        $this->student = $this->createStudent($this->institution, 'Certificate Student');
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

    private function createStudent(Institution $institution, string $name, string $status = 'admitted'): Student
    {
        return Student::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'student_number' => 'STU-'.Str::upper(Str::random(8)),
            'full_name' => $name,
            'gender' => 'other',
            'date_of_birth' => '2012-01-01',
            'status' => $status,
            'admitted_at' => now(),
        ]);
    }

    private function tenantRequest()
    {
        return $this->withToken($this->token)->withHeader('X-Institution-ID', $this->institution->public_id);
    }
}
