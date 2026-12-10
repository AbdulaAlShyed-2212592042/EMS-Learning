<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\AcademicSession;
use App\Models\FeeReceipt;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentScholarship;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FinanceManagementTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'StrongPass1234';

    private Institution $institution;

    private string $token;

    private string $studentPublicId;

    private string $sessionId;

    private string $classId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        [$this->institution, $this->token] = $this->createTenant();
        $this->createAcademicStructure();
        $this->studentPublicId = $this->admitStudent();
    }

    public function test_monthly_invoices_apply_fixed_scholarship_caps_to_oldest_due_balance_first(): void
    {
        $earlyCategory = $this->createCategory('Older monthly fee', 5000, 10);
        $lateCategory = $this->createCategory('Later monthly fee', 7000, 20);
        $startsOn = now()->startOfMonth()->toDateString();
        $this->createAssignment($earlyCategory, $startsOn);
        $this->createAssignment($lateCategory, $startsOn);

        $student = Student::query()
            ->where('institution_id', $this->institution->id)
            ->where('public_id', $this->studentPublicId)
            ->firstOrFail();
        StudentScholarship::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'academic_session_id' => AcademicSession::query()
                ->where('institution_id', $this->institution->id)
                ->where('public_id', $this->sessionId)
                ->firstOrFail()
                ->id,
            'name' => 'Session tuition cap',
            'type' => 'need_based',
            'amount_minor' => 6000,
            'percentage' => null,
            'currency' => 'BDT',
            'effective_from' => $startsOn,
            'expires_on' => null,
            'status' => 'approved',
            'reason' => 'Approved assistance',
            'created_by' => null,
            'decided_by' => null,
            'decided_at' => null,
        ]);

        $period = now()->format('Y-m');
        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => $period])
            ->assertOk()
            ->assertJsonPath('data.created', 2);

        $invoices = \Illuminate\Support\Facades\DB::table('fee_invoices')
            ->where('institution_id', $this->institution->id)
            ->where('billing_period', $period)
            ->orderBy('due_date')
            ->get();
        $this->assertCount(2, $invoices);
        $this->assertSame(5000, (int) $invoices[0]->scholarship_discount_minor);
        $this->assertSame(1000, (int) $invoices[1]->scholarship_discount_minor);
        $this->assertSame(0, (int) $invoices[0]->total_minor);
        $this->assertSame(6000, (int) $invoices[1]->total_minor);
        $this->assertDatabaseCount('fee_scholarship_allocations', 2);

        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => $period])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.existing', 2);
        $this->assertDatabaseCount('fee_scholarship_allocations', 2);
    }

    public function test_manual_payment_requires_independent_verification_allocates_fifo_and_refunds_auditably(): void
    {
        $firstCategory = $this->createCategory('First due', 5000, 10);
        $selectedCategory = $this->createCategory('Selected invoice', 7000, 20);
        $startsOn = now()->startOfMonth()->toDateString();
        $this->createAssignment($firstCategory, $startsOn);
        $this->createAssignment($selectedCategory, $startsOn);
        $period = now()->format('Y-m');
        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => $period])
            ->assertOk();

        $invoices = \Illuminate\Support\Facades\DB::table('fee_invoices')
            ->where('institution_id', $this->institution->id)
            ->where('billing_period', $period)
            ->get()
            ->keyBy('category_name');
        $olderInvoice = $invoices['First due'];
        $selectedInvoice = $invoices['Selected invoice'];
        $paymentData = [
            'student_public_id' => $this->studentPublicId,
            'amount_minor' => 15000,
            'method' => 'bank_transfer',
            'reference' => 'bank-ref-17',
            'payment_date' => now()->toDateString(),
            'idempotency_key' => (string) Str::uuid(),
            'invoice_public_ids' => [$selectedInvoice->public_id],
        ];
        $payment = $this->tenantRequest()
            ->postJson('/api/v1/finance/payments', $paymentData)
            ->assertCreated()
            ->json('data');
        $this->tenantRequest()
            ->postJson("/api/v1/finance/payments/{$payment['public_id']}/verify", [])
            ->assertUnprocessable();
        $this->assertDatabaseHas('fee_payments', ['public_id' => $payment['public_id'], 'status' => 'pending']);

        $this->tenantRequest()
            ->postJson('/api/v1/finance/payments', $paymentData)
            ->assertCreated()
            ->assertJsonPath('data.public_id', $payment['public_id']);
        $conflictingPayment = $paymentData;
        $conflictingPayment['amount_minor']++;
        $this->tenantRequest()
            ->postJson('/api/v1/finance/payments', $conflictingPayment)
            ->assertConflict();
        $verifierToken = $this->createAccountant();
        Auth::forgetGuards();
        $this->userRequest($verifierToken)
            ->postJson("/api/v1/finance/payments/{$payment['public_id']}/verify", [])
            ->assertOk()
            ->assertJsonPath('data.status', 'verified');

        $this->assertDatabaseHas('fee_payment_allocations', [
            'fee_invoice_id' => $selectedInvoice->id,
            'amount_minor' => 7000,
            'allocation_type' => 'payment',
        ]);
        $this->assertDatabaseHas('fee_payment_allocations', [
            'fee_invoice_id' => $olderInvoice->id,
            'amount_minor' => 5000,
            'allocation_type' => 'payment',
        ]);
        $this->assertDatabaseHas('fee_student_credit_ledger', [
            'fee_payment_id' => $payment['id'],
            'entry_type' => 'surplus',
            'amount_minor' => 3000,
        ]);
        $this->assertDatabaseHas('fee_receipts', [
            'fee_payment_id' => $payment['id'],
            'status' => 'issued',
            'amount_minor' => 15000,
        ]);
        $receipt = \Illuminate\Support\Facades\DB::table('fee_receipts')
            ->where('fee_payment_id', $payment['id'])
            ->first();
        $this->tenantRequest()
            ->getJson("/api/v1/finance/receipts/{$receipt->public_id}")
            ->assertOk()
            ->assertJsonPath('data.receipt_number', $receipt->receipt_number)
            ->assertJsonPath('data.snapshot.receipt_title_bn', 'পেমেন্ট রসিদ');
        $pdf = $this->tenantRequest()->get("/api/v1/finance/receipts/{$receipt->public_id}/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $receiptModel = FeeReceipt::query()->findOrFail($receipt->id);
        try {
            $receiptModel->forceFill(['snapshot' => ['rewritten' => true]])->save();
            $this->fail('Issued receipt snapshots must not be changed.');
        } catch (\LogicException $exception) {
            $this->assertSame('Issued receipt details are immutable.', $exception->getMessage());
        }

        $this->tenantRequest()
            ->getJson('/api/v1/finance/reports')
            ->assertOk()
            ->assertJsonPath('data.collections.today_minor', 15000);
        $nextPeriod = now()->addMonth()->format('Y-m');
        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => $nextPeriod])
            ->assertOk()
            ->assertJsonPath('data.created', 2);
        $creditInvoice = \Illuminate\Support\Facades\DB::table('fee_invoices')
            ->where('institution_id', $this->institution->id)
            ->where('billing_period', $nextPeriod)
            ->where('settled_minor', '>', 0)
            ->first();
        $this->assertNotNull($creditInvoice);
        $this->assertSame(3000, (int) $creditInvoice->settled_minor);

        Auth::forgetGuards();
        $this->tenantRequest()
            ->postJson("/api/v1/finance/payments/{$payment['public_id']}/refunds", [
                'amount_minor' => 4000,
                'reason' => 'Partial overpayment refund',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
        $refund = \Illuminate\Support\Facades\DB::table('fee_refunds')
            ->where('fee_payment_id', $payment['id'])
            ->first();
        $this->tenantRequest()
            ->postJson("/api/v1/finance/refunds/{$refund->public_id}/approve", [])
            ->assertUnprocessable();

        Auth::forgetGuards();
        $this->userRequest($verifierToken)
            ->postJson("/api/v1/finance/refunds/{$refund->public_id}/approve", [])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('fee_invoices', [
            'id' => $olderInvoice->id,
            'settled_minor' => 4000,
        ]);
        $this->assertSame(
            -4000,
            (int) \Illuminate\Support\Facades\DB::table('fee_payment_allocations')
                ->where('fee_refund_id', $refund->id)
                ->where('allocation_type', 'refund_reversal')
                ->sum('amount_minor'),
        );
        $this->assertDatabaseHas('fee_receipts', [
            'fee_payment_id' => $payment['id'],
            'status' => 'issued',
        ]);

        Auth::forgetGuards();
        $this->tenantRequest()
            ->postJson("/api/v1/finance/payments/{$payment['public_id']}/refunds", [
                'amount_minor' => 11000,
                'reason' => 'Return remaining payment balance',
            ])
            ->assertCreated();
        $secondRefund = \Illuminate\Support\Facades\DB::table('fee_refunds')
            ->where('fee_payment_id', $payment['id'])
            ->where('status', 'pending')
            ->first();
        Auth::forgetGuards();
        $this->userRequest($verifierToken)
            ->postJson("/api/v1/finance/refunds/{$secondRefund->public_id}/approve", [])
            ->assertOk();
        $this->assertDatabaseHas('fee_payments', [
            'id' => $payment['id'],
            'status' => 'refunded',
            'refunded_minor' => 15000,
        ]);
        $this->assertDatabaseHas('fee_invoices', ['id' => $olderInvoice->id, 'settled_minor' => 0]);
        $this->assertDatabaseHas('fee_invoices', ['id' => $selectedInvoice->id, 'settled_minor' => 0]);
        $this->assertDatabaseHas('fee_invoices', ['id' => $creditInvoice->id, 'settled_minor' => 0]);
        $this->assertSame(
            0,
            (int) \Illuminate\Support\Facades\DB::table('fee_student_credit_ledger')
                ->where('fee_payment_id', $payment['id'])
                ->sum('amount_minor'),
        );

        $receipt = \Illuminate\Support\Facades\DB::table('fee_receipts')
            ->where('fee_payment_id', $payment['id'])
            ->first();
        Auth::forgetGuards();
        $this->tenantRequest()
            ->postJson("/api/v1/finance/receipts/{$receipt->public_id}/cancel", [
                'reason' => 'Payment fully refunded',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseHas('fee_receipts', [
            'id' => $receipt->id,
            'status' => 'cancelled',
            'snapshot->student_name' => 'Finance Test Student',
        ]);
    }

    public function test_finance_reads_are_tenant_scoped_and_parent_role_cannot_view_the_institution_ledger(): void
    {
        $parent = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Finance Parent',
            'email' => 'finance-parent-'.Str::random(8).'@example.test',
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $parent->id,
            'status' => 'active',
        ]);
        $parentRole = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', 'parent')
            ->firstOrFail();
        $membership->roles()->attach($parentRole, ['institution_id' => $this->institution->id]);
        $this->assertFalse($membership->fresh()->hasPermission('finance.ledger.read'));
        $parentToken = $parent->createToken('parent-finance')->plainTextToken;
        Auth::forgetGuards();
        $this->userRequest($parentToken)
            ->getJson('/api/v1/finance/invoices')
            ->assertForbidden();

        [$foreignInstitution, $foreignToken] = $this->createTenant('Foreign Finance School');

        $category = $this->createCategory('Tenant scoped fee', 1000, 10, 'one_off');
        $assignment = $this->createAssignment($category, now()->startOfMonth()->toDateString());
        $this->tenantRequest()
            ->postJson("/api/v1/finance/assignments/{$assignment}/issue", [])
            ->assertOk();
        $invoice = \Illuminate\Support\Facades\DB::table('fee_invoices')
            ->where('institution_id', $this->institution->id)
            ->first();
        $student = Student::query()
            ->where('institution_id', $this->institution->id)
            ->where('public_id', $this->studentPublicId)
            ->firstOrFail();
        $guardianId = \Illuminate\Support\Facades\DB::table('guardians')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'full_name' => 'Finance Parent',
            'email' => $parent->email,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('student_guardians')->insert([
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'guardian_id' => $guardianId,
            'relationship' => 'parent',
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Auth::forgetGuards();
        $this->userRequest($parentToken)
            ->getJson('/api/v1/finance/me')
            ->assertOk()
            ->assertJsonFragment([
                'type' => 'invoice',
                'title' => $invoice->invoice_number,
                'balance_minor' => (int) $invoice->total_minor,
            ]);

        $payment = $this->tenantRequest()
            ->postJson('/api/v1/finance/payments', [
                'student_public_id' => $this->studentPublicId,
                'amount_minor' => (int) $invoice->total_minor,
                'method' => 'cash',
                'payment_date' => now()->toDateString(),
                'idempotency_key' => (string) Str::uuid(),
                'invoice_public_ids' => [$invoice->public_id],
            ])
            ->assertCreated()
            ->json('data');
        $accountantToken = $this->createAccountant();
        Auth::forgetGuards();
        $this->userRequest($accountantToken)
            ->postJson("/api/v1/finance/payments/{$payment['public_id']}/verify", [])
            ->assertOk();
        $receipt = \Illuminate\Support\Facades\DB::table('fee_receipts')
            ->where('fee_payment_id', $payment['id'])
            ->first();
        Auth::forgetGuards();
        $this->userRequest($parentToken)
            ->getJson('/api/v1/finance/me')
            ->assertOk()
            ->assertJsonFragment([
                'type' => 'receipt',
                'title' => $receipt->receipt_number,
                'amount_minor' => (int) $receipt->amount_minor,
            ]);
        $studentEmail = 'finance-student-'.Str::random(8).'@example.test';
        $student->forceFill(['email' => $studentEmail])->save();
        $studentUser = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Finance Student',
            'email' => $studentEmail,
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
        $this->userRequest($studentUser->createToken('student-finance')->plainTextToken)
            ->getJson('/api/v1/finance/me')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['type' => 'invoice', 'title' => $invoice->invoice_number])
            ->assertJsonFragment(['type' => 'receipt', 'title' => $receipt->receipt_number]);

        $this->userRequest($foreignToken, $foreignInstitution->public_id)
            ->getJson("/api/v1/finance/invoices/{$invoice->public_id}")
            ->assertNotFound();
        $this->tenantRequest()
            ->postJson('/api/v1/finance/payments', [
                'student_public_id' => (string) Str::ulid(),
                'amount_minor' => 1000,
                'method' => 'cash',
                'payment_date' => now()->toDateString(),
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertNotFound();
        $this->assertDatabaseCount('fee_payments', 1);
    }

    public function test_existing_active_user_can_be_assigned_as_a_tenant_scoped_finance_approver(): void
    {
        $accountant = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Assigned Finance Approver',
            'email' => 'assigned-finance-'.Str::random(8).'@example.test',
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);

        $this->tenantRequest()
            ->postJson('/api/v1/institution/finance-approvers', ['email' => strtoupper($accountant->email)])
            ->assertCreated()
            ->assertJsonPath('data.user.id', $accountant->public_id)
            ->assertJsonPath('data.roles.0', 'accountant');

        $membership = Membership::query()
            ->where('institution_id', $this->institution->id)
            ->where('user_id', $accountant->id)
            ->firstOrFail();
        $this->assertTrue($membership->hasPermission('finance.payments.verify'));
        $this->assertFalse($membership->hasPermission('members.manage'));
        $this->assertDatabaseHas('audit_events', [
            'action' => 'institution.finance_approver.assigned',
            'institution_id' => $this->institution->id,
            'user_id' => $this->institution->created_by,
        ]);

        $accountantToken = $accountant->createToken('assigned-finance-approver')->plainTextToken;
        $this->userRequest($accountantToken)
            ->getJson('/api/v1/finance/categories')
            ->assertOk();
        $this->userRequest($accountantToken)
            ->getJson('/api/v1/institution/members')
            ->assertForbidden();

        [$foreignInstitution] = $this->createTenant('Foreign Assignment School');
        $this->userRequest($this->token, $foreignInstitution->public_id)
            ->postJson('/api/v1/institution/finance-approvers', ['email' => $accountant->email])
            ->assertNotFound();

        $teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Finance Access Teacher',
            'email' => 'teacher-finance-'.Str::random(8).'@example.test',
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        $teacherMembership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $teacher->id,
            'status' => 'active',
        ]);
        $teacherRole = Role::query()
            ->where('institution_id', $this->institution->id)
            ->where('slug', 'teacher')
            ->firstOrFail();
        $teacherMembership->roles()->attach($teacherRole, ['institution_id' => $this->institution->id]);
        $teacherToken = $teacher->createToken('finance-access-teacher')->plainTextToken;

        $this->userRequest($teacherToken)
            ->postJson('/api/v1/institution/finance-approvers', ['email' => $accountant->email])
            ->assertForbidden();
    }

    public function test_bulk_assignments_are_year_scoped_and_roll_back_all_records_on_duplicate(): void
    {
        $secondStudentPublicId = $this->admitStudent();
        $yearPublicId = \Illuminate\Support\Facades\DB::table('academic_years')
            ->where('institution_id', $this->institution->id)
            ->where('id', \Illuminate\Support\Facades\DB::table('academic_sessions')
                ->where('institution_id', $this->institution->id)
                ->where('public_id', $this->sessionId)
                ->value('academic_year_id'))
            ->value('public_id');
        $category = $this->createCategory('Bulk tuition', 4200, 10);
        $startsOn = now()->startOfMonth()->toDateString();
        $response = $this->tenantRequest()
            ->postJson('/api/v1/finance/assignments/bulk', [
                'category_public_id' => $category,
                'academic_year_public_id' => $yearPublicId,
                'student_public_ids' => [$this->studentPublicId, $secondStudentPublicId],
                'starts_on' => $startsOn,
            ])
            ->assertCreated()
            ->assertJsonPath('data.created', 2);
        $this->assertCount(2, $response->json('data.assignment_public_ids'));
        $this->assertDatabaseCount('fee_assignments', 2);
        $this->assertDatabaseHas('fee_assignments', [
            'public_id' => $response->json('data.assignment_public_ids.0'),
            'academic_year_id' => \Illuminate\Support\Facades\DB::table('academic_years')
                ->where('public_id', $yearPublicId)
                ->value('id'),
        ]);

        $period = now()->format('Y-m');
        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => $period])
            ->assertOk()
            ->assertJsonPath('data.created', 2);
        $this->assertDatabaseCount('fee_invoices', 2);
        $this->assertDatabaseHas('fee_invoices', [
            'student_id' => Student::query()->where('public_id', $this->studentPublicId)->value('id'),
            'academic_year_id' => \Illuminate\Support\Facades\DB::table('academic_years')
                ->where('public_id', $yearPublicId)
                ->value('id'),
            'class_id' => \Illuminate\Support\Facades\DB::table('academic_classes')
                ->where('public_id', $this->classId)
                ->value('id'),
            'section_id' => \Illuminate\Support\Facades\DB::table('academic_sections')
                ->where('public_id', $this->sectionId)
                ->value('id'),
        ]);

        $filters = http_build_query([
            'academic_year_public_id' => $yearPublicId,
            'class_public_id' => $this->classId,
            'from_date' => now()->toDateString(),
            'to_date' => now()->toDateString(),
        ]);
        $this->tenantRequest()
            ->getJson('/api/v1/finance/invoices?'.$filters)
            ->assertOk()
            ->assertJsonPath('total', 2);
        $this->tenantRequest()
            ->getJson('/api/v1/finance/reports?'.$filters)
            ->assertOk()
            ->assertJsonPath('data.invoice_count', 2)
            ->assertJsonPath('data.billed_minor', 8400);
        $export = $this->tenantRequest()
            ->get('/api/v1/finance/reports/export.csv?'.$filters)
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Bulk tuition', $export->streamedContent());

        $thirdStudentPublicId = $this->admitStudent();
        $thirdStudent = Student::query()->where('public_id', $thirdStudentPublicId)->firstOrFail();
        $this->tenantRequest()
            ->postJson('/api/v1/finance/assignments/bulk', [
                'category_public_id' => $category,
                'academic_year_public_id' => $yearPublicId,
                'student_public_ids' => [$thirdStudentPublicId, $this->studentPublicId],
                'starts_on' => $startsOn,
            ])
            ->assertConflict();
        $this->assertDatabaseMissing('fee_assignments', [
            'institution_id' => $this->institution->id,
            'student_id' => $thirdStudent->id,
            'fee_category_id' => \Illuminate\Support\Facades\DB::table('fee_categories')
                ->where('public_id', $category)
                ->value('id'),
        ]);
        $this->assertDatabaseCount('fee_assignments', 2);
    }

    public function test_category_updates_and_deactivation_preserve_existing_assignments(): void
    {
        $categoryPublicId = $this->createCategory('Editable category', 1800, 12);
        $assignmentPublicId = $this->createAssignment($categoryPublicId, now()->startOfMonth()->toDateString());

        $this->tenantRequest()
            ->patchJson("/api/v1/finance/categories/{$categoryPublicId}", [
                'name' => 'Updated category',
                'amount_minor' => 2100,
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.amount_minor', 2100);
        $this->assertDatabaseHas('fee_assignments', [
            'public_id' => $assignmentPublicId,
            'status' => 'active',
        ]);

        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => now()->format('Y-m')])
            ->assertOk()
            ->assertJsonPath('data.created', 0);
        $this->assertDatabaseCount('fee_invoices', 0);

        $this->tenantRequest()
            ->patchJson("/api/v1/finance/categories/{$categoryPublicId}", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
        $this->tenantRequest()
            ->patchJson("/api/v1/finance/categories/{$categoryPublicId}", ['name' => 'Current category'])
            ->assertOk();
        $duplicateCategory = $this->createCategory('Tuition', 1000, 10);
        $this->tenantRequest()
            ->patchJson("/api/v1/finance/categories/{$categoryPublicId}", ['name' => 'Tuition'])
            ->assertConflict();
        $this->assertDatabaseHas('fee_categories', [
            'public_id' => $duplicateCategory,
            'name' => 'Tuition',
        ]);
    }

    public function test_invoice_discounts_require_a_different_authorized_approver(): void
    {
        $category = $this->createCategory('Approval tuition', 5000, 10);
        $this->createAssignment($category, now()->startOfMonth()->toDateString());
        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => now()->format('Y-m')])
            ->assertOk();
        $invoice = \Illuminate\Support\Facades\DB::table('fee_invoices')
            ->where('institution_id', $this->institution->id)
            ->first();

        $adjustment = $this->tenantRequest()
            ->postJson("/api/v1/finance/invoices/{$invoice->public_id}/adjustments", [
                'type' => 'discount',
                'amount_minor' => 1200,
                'reason' => 'Approved family concession request',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->json('data');
        $this->assertDatabaseHas('fee_invoices', [
            'id' => $invoice->id,
            'total_minor' => 5000,
        ]);
        $this->tenantRequest()
            ->postJson("/api/v1/finance/adjustments/{$adjustment['public_id']}/approve", [])
            ->assertUnprocessable();
        $this->assertDatabaseHas('fee_invoice_adjustments', [
            'public_id' => $adjustment['public_id'],
            'status' => 'pending',
        ]);

        $approverToken = $this->createAccountant();
        Auth::forgetGuards();
        $this->userRequest($approverToken)
            ->postJson("/api/v1/finance/adjustments/{$adjustment['public_id']}/approve", [])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('fee_invoices', [
            'id' => $invoice->id,
            'manual_discount_minor' => 1200,
            'total_minor' => 3800,
        ]);

        Auth::forgetGuards();
        $rejectedAdjustment = $this->tenantRequest()
            ->postJson("/api/v1/finance/invoices/{$invoice->public_id}/adjustments", [
                'type' => 'waiver',
                'amount_minor' => 500,
                'reason' => 'Second concession request',
            ])
            ->assertOk()
            ->json('data');
        Auth::forgetGuards();
        $this->userRequest($approverToken)
            ->postJson("/api/v1/finance/adjustments/{$rejectedAdjustment['public_id']}/reject", [
                'reason' => 'Supporting documents are incomplete.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
        $this->assertDatabaseHas('fee_invoices', [
            'id' => $invoice->id,
            'manual_discount_minor' => 1200,
            'total_minor' => 3800,
        ]);
    }

    public function test_one_off_invoices_can_be_issued_and_late_fees_are_applied_once(): void
    {
        $category = $this->createCategory('One-off registration', 2500, 1, 'one_off', 500, 0);
        $assignment = $this->createAssignment($category, now()->startOfMonth()->toDateString());
        $student = Student::query()
            ->where('institution_id', $this->institution->id)
            ->where('public_id', $this->studentPublicId)
            ->firstOrFail();
        $this->assertDatabaseHas('student_enrollments', [
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'status' => 'admitted',
        ]);
        $this->tenantRequest()
            ->postJson("/api/v1/finance/assignments/{$assignment}/issue", [])
            ->assertOk()
            ->assertJsonPath('data.created', 1);
        $invoice = \Illuminate\Support\Facades\DB::table('fee_invoices')
            ->where('institution_id', $this->institution->id)
            ->first();
        $this->assertSame(2500, (int) $invoice->total_minor);

        \Illuminate\Support\Facades\DB::table('fee_invoices')
            ->where('id', $invoice->id)
            ->update(['due_date' => now()->subDays(3)->toDateString()]);
        $this->artisan('finance:apply-late-fees')->assertExitCode(0);
        $this->artisan('finance:apply-late-fees')->assertExitCode(0);
        $this->assertDatabaseHas('fee_invoices', [
            'id' => $invoice->id,
            'total_minor' => 3000,
            'late_fee_minor' => 500,
            'status' => 'overdue',
        ]);

        $adjustment = $this->tenantRequest()
            ->postJson("/api/v1/finance/invoices/{$invoice->public_id}/adjustments", [
                'type' => 'deadline_extension',
                'new_due_date' => now()->addDays(10)->toDateString(),
                'reason' => 'Approved extension',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->json('data');
        $this->assertDatabaseHas('fee_invoice_adjustments', [
            'fee_invoice_id' => $invoice->id,
            'adjustment_type' => 'deadline_extension',
            'status' => 'pending',
        ]);
        $approverToken = $this->createAccountant();
        Auth::forgetGuards();
        $this->userRequest($approverToken)
            ->postJson("/api/v1/finance/adjustments/{$adjustment['public_id']}/approve", [])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('fee_invoices', [
            'id' => $invoice->id,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);
    }

    public function test_payment_verification_rolls_back_when_receipt_creation_fails(): void
    {
        $category = $this->createCategory('Rollback fee', 2000, 10);
        $this->createAssignment($category, now()->startOfMonth()->toDateString());
        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => now()->format('Y-m')])
            ->assertOk();
        $invoice = \Illuminate\Support\Facades\DB::table('fee_invoices')
            ->where('institution_id', $this->institution->id)
            ->first();
        $payment = $this->tenantRequest()
            ->postJson('/api/v1/finance/payments', [
                'student_public_id' => $this->studentPublicId,
                'amount_minor' => 2000,
                'method' => 'cash',
                'payment_date' => now()->toDateString(),
                'idempotency_key' => (string) Str::uuid(),
                'invoice_public_ids' => [$invoice->public_id],
            ])
            ->assertCreated()
            ->json('data');
        $receipt = FeeReceipt::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'fee_payment_id' => $payment['id'],
            'receipt_number' => 'RCP-ROLLBACK-'.Str::upper(Str::random(8)),
            'amount_minor' => 2000,
            'currency' => 'BDT',
            'snapshot' => ['fixture' => 'forces unique receipt conflict'],
            'issued_at' => now(),
            'issued_by' => $this->institution->created_by,
            'status' => 'issued',
        ]);
        $verifierToken = $this->createAccountant();
        $this->withoutExceptionHandling();

        try {
            $this->userRequest($verifierToken)
                ->postJson("/api/v1/finance/payments/{$payment['public_id']}/verify", []);
            $this->fail('Verification should fail when duplicate receipt creation is rejected.');
        } catch (QueryException) {
            $this->assertDatabaseHas('fee_receipts', ['id' => $receipt->id]);
        }

        $this->assertDatabaseHas('fee_payments', ['id' => $payment['id'], 'status' => 'pending']);
        $this->assertDatabaseHas('fee_invoices', ['id' => $invoice->id, 'settled_minor' => 0]);
        $this->assertDatabaseMissing('fee_payment_allocations', ['fee_payment_id' => $payment['id']]);
        $this->assertDatabaseCount('fee_receipts', 1);
    }

    public function test_class_assignment_is_monthly_and_rejects_overlapping_duplicate_assignment(): void
    {
        $category = $this->createCategory('Class tuition', 3000, 10);
        $assignment = [
            'category_public_id' => $category,
            'class_public_id' => $this->classId,
            'starts_on' => now()->startOfMonth()->toDateString(),
        ];
        $this->tenantRequest()
            ->postJson('/api/v1/finance/assignments', $assignment)
            ->assertCreated();
        $this->tenantRequest()
            ->postJson('/api/v1/finance/assignments', $assignment)
            ->assertConflict();

        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => now()->format('Y-m')])
            ->assertOk()
            ->assertJsonPath('data.created', 1);
        $this->tenantRequest()
            ->postJson('/api/v1/finance/invoices/generate-monthly', ['period' => now()->format('Y-m')])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.existing', 1);
        $this->assertDatabaseCount('fee_invoices', 1);
    }

    private function createCategory(
        string $name,
        int $amountMinor,
        int $dueDay,
        string $frequency = 'monthly',
        int $lateFeeMinor = 0,
        int $graceDays = 0,
    ): string {
        return $this->tenantRequest()
            ->postJson('/api/v1/finance/categories', [
                'name' => $name,
                'frequency' => $frequency,
                'amount_minor' => $amountMinor,
                'due_day' => $dueDay,
                'grace_days' => $graceDays,
                'late_fee_minor' => $lateFeeMinor,
            ])
            ->assertCreated()
            ->json('data.public_id');
    }

    private function createAssignment(
        string $categoryPublicId,
        string $startsOn,
        ?string $academicYearPublicId = null,
    ): string
    {
        return $this->tenantRequest()
            ->postJson('/api/v1/finance/assignments', [
                'category_public_id' => $categoryPublicId,
                'academic_year_public_id' => $academicYearPublicId,
                'student_public_id' => $this->studentPublicId,
                'starts_on' => $startsOn,
            ])
            ->assertCreated()
            ->json('data.public_id');
    }

    private function createAcademicStructure(): void
    {
        $this->sessionId = $this->tenantRequest()
            ->postJson('/api/v1/academic-sessions', [
                'name' => 'Finance '.Str::random(6),
                'starts_on' => now()->startOfYear()->toDateString(),
                'ends_on' => now()->addYear()->endOfYear()->toDateString(),
                'status' => 'active',
            ])
            ->assertCreated()
            ->json('data.id');
        $this->classId = $this->tenantRequest()
            ->postJson('/api/v1/academic-classes', ['name' => 'Finance Class '.Str::random(6)])
            ->assertCreated()
            ->json('data.id');
        $section = $this->tenantRequest()
            ->postJson("/api/v1/academic-classes/{$this->classId}/sections", ['name' => 'A'])
            ->assertCreated()
            ->json('data.id');
        $this->sectionId = $section;
    }

    private string $sectionId;

    private function admitStudent(): string
    {
        $studentPublicId = $this->tenantRequest()
            ->postJson('/api/v1/students', [
                'academic_session_id' => $this->sessionId,
                'class_id' => $this->classId,
                'section_id' => $this->sectionId,
                'full_name' => 'Finance Test Student',
                'student_number' => 'FIN-'.Str::upper(Str::random(8)),
                'gender' => 'female',
                'date_of_birth' => '2013-04-15',
                'roll_number' => 'R-'.Str::upper(Str::random(6)),
            ])
            ->assertCreated()
            ->json('data.id');
        $this->tenantRequest()->postJson("/api/v1/students/{$studentPublicId}/approve")->assertOk();

        return $studentPublicId;
    }

    private function createTenant(string $name = 'Finance Test School'): array
    {
        $email = 'finance-admin-'.Str::random(8).'@example.test';
        $response = $this->postJson('/api/v1/institutions/register', [
            'institution_name' => $name.' '.Str::random(6),
            'institution_type' => 'school',
            'admin_name' => 'Finance Administrator',
            'admin_email' => $email,
            'admin_password' => self::PASSWORD,
            'admin_password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $institution = Institution::query()
            ->where('public_id', $response->json('data.institution.id'))
            ->firstOrFail();
        $institution->update(['status' => 'active']);
        $user = User::query()->where('public_id', $response->json('data.user.id'))->firstOrFail();

        return [$institution, $user->createToken('finance-test')->plainTextToken];
    }

    private function createAccountant(): string
    {
        $user = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Finance Verifier',
            'email' => 'finance-verifier-'.Str::random(8).'@example.test',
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
            ->where('slug', 'accountant')
            ->firstOrFail();
        $membership->roles()->attach($role, ['institution_id' => $this->institution->id]);

        return $user->createToken('finance-verifier')->plainTextToken;
    }

    private function tenantRequest()
    {
        return $this->userRequest($this->token, $this->institution->public_id);
    }

    private function userRequest(string $token, ?string $institutionId = null)
    {
        Auth::forgetGuards();

        return $this->withToken($token)
            ->withHeader('X-Institution-ID', $institutionId ?? $this->institution->public_id);
    }
}
