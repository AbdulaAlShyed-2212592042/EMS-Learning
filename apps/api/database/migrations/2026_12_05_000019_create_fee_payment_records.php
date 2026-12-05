<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_categories', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->string('frequency', 20);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->unsignedTinyInteger('due_day')->default(10);
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->unsignedBigInteger('late_fee_minor')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'is_active', 'frequency']);
        });

        DB::statement(
            "ALTER TABLE fee_categories ADD CONSTRAINT fee_categories_frequency_check
             CHECK (frequency IN ('monthly', 'one_off'))",
        );
        DB::statement(
            'ALTER TABLE fee_categories ADD CONSTRAINT fee_categories_values_check
             CHECK (amount_minor > 0 AND due_day BETWEEN 1 AND 31 AND currency = \'BDT\')',
        );

        Schema::create('fee_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee_category_id');
            $table->unsignedBigInteger('student_id')->nullable();
            $table->unsignedBigInteger('class_id')->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['fee_category_id', 'institution_id'], 'fee_assignments_category_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_categories')->restrictOnDelete();
            $table->foreign(['student_id', 'institution_id'], 'fee_assignments_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->foreign(['class_id', 'institution_id'], 'fee_assignments_class_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_classes')->restrictOnDelete();
            $table->index(['institution_id', 'status', 'starts_on', 'ends_on']);
        });
        DB::statement(
            'ALTER TABLE fee_assignments ADD CONSTRAINT fee_assignments_target_check
             CHECK ((student_id IS NOT NULL AND class_id IS NULL) OR (student_id IS NULL AND class_id IS NOT NULL))',
        );
        DB::statement(
            'ALTER TABLE fee_assignments ADD CONSTRAINT fee_assignments_amounts_check
             CHECK ((amount_minor IS NULL OR amount_minor > 0) AND (ends_on IS NULL OR ends_on >= starts_on)
             AND status IN (\'active\', \'inactive\'))',
        );
        DB::statement(
            'CREATE UNIQUE INDEX fee_assignments_active_target_unique
             ON fee_assignments (
                 institution_id,
                 fee_category_id,
                 COALESCE(student_id, 0),
                 COALESCE(class_id, 0),
                 starts_on
             ) WHERE status = \'active\'',
        );

        Schema::create('fee_invoices', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee_assignment_id');
            $table->unsignedBigInteger('fee_category_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->string('category_name', 160);
            $table->string('billing_period', 50);
            $table->string('invoice_number', 80);
            $table->char('currency', 3)->default('BDT');
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('scholarship_discount_minor')->default(0);
            $table->unsignedBigInteger('manual_discount_minor')->default(0);
            $table->unsignedBigInteger('late_fee_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('settled_minor')->default(0);
            $table->date('due_date');
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->timestampTz('late_fee_applied_at')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestampTz('issued_at');
            $table->timestampsTz();
            $table->unique(['institution_id', 'invoice_number']);
            $table->unique(['institution_id', 'fee_assignment_id', 'student_id', 'billing_period'], 'fee_invoices_period_unique');
            $table->unique(['id', 'institution_id']);
            $table->foreign(['fee_assignment_id', 'institution_id'], 'fee_invoices_assignment_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_assignments')->restrictOnDelete();
            $table->foreign(['fee_category_id', 'institution_id'], 'fee_invoices_category_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_categories')->restrictOnDelete();
            $table->foreign(['student_id', 'institution_id'], 'fee_invoices_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->foreign(['academic_session_id', 'institution_id'], 'fee_invoices_session_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_sessions')->restrictOnDelete();
            $table->index(['institution_id', 'status', 'due_date']);
            $table->index(['institution_id', 'student_id', 'billing_period']);
        });
        DB::statement(
            'ALTER TABLE fee_invoices ADD CONSTRAINT fee_invoices_amounts_check
             CHECK (amount_minor > 0 AND total_minor >= 0 AND settled_minor <= total_minor AND currency = \'BDT\')',
        );
        DB::statement(
            "ALTER TABLE fee_invoices ADD CONSTRAINT fee_invoices_status_check
             CHECK (status IN ('open', 'partial', 'paid', 'overdue', 'void'))",
        );

        Schema::create('fee_payments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->string('method', 24);
            $table->string('reference', 120)->nullable();
            $table->uuid('idempotency_key');
            $table->char('request_hash', 64);
            $table->date('payment_date');
            $table->string('status', 24)->default('pending');
            $table->string('reason', 500)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->timestampsTz();
            $table->unique(['institution_id', 'idempotency_key']);
            $table->unique(['id', 'institution_id']);
            $table->foreign(['student_id', 'institution_id'], 'fee_payments_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->index(['institution_id', 'status', 'payment_date']);
            $table->index(['institution_id', 'student_id', 'payment_date']);
        });
        DB::statement(
            "ALTER TABLE fee_payments ADD CONSTRAINT fee_payments_method_check
             CHECK (method IN ('cash', 'bank_transfer', 'other'))",
        );
        DB::statement(
            "ALTER TABLE fee_payments ADD CONSTRAINT fee_payments_status_check
             CHECK (status IN ('pending', 'verified', 'rejected', 'partially_refunded', 'refunded'))",
        );
        DB::statement(
            'ALTER TABLE fee_payments ADD CONSTRAINT fee_payments_amounts_check
             CHECK (amount_minor > 0 AND refunded_minor <= amount_minor AND currency = \'BDT\')',
        );

        Schema::create('fee_payment_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee_payment_id');
            $table->unsignedBigInteger('fee_invoice_id');
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();
            $table->unique(['fee_payment_id', 'fee_invoice_id']);
            $table->foreign(['fee_payment_id', 'institution_id'], 'fee_payment_targets_payment_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_payments')->cascadeOnDelete();
            $table->foreign(['fee_invoice_id', 'institution_id'], 'fee_payment_targets_invoice_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_invoices')->restrictOnDelete();
        });

        Schema::create('fee_refunds', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee_payment_id');
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 20)->default('pending');
            $table->string('reason', 500);
            $table->string('decision_reason', 500)->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['fee_payment_id', 'institution_id'], 'fee_refunds_payment_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_payments')->restrictOnDelete();
            $table->index(['institution_id', 'status', 'created_at']);
        });
        DB::statement(
            "ALTER TABLE fee_refunds ADD CONSTRAINT fee_refunds_status_check
             CHECK (status IN ('pending', 'approved', 'rejected'))",
        );
        DB::statement(
            'ALTER TABLE fee_refunds ADD CONSTRAINT fee_refunds_amount_check CHECK (amount_minor > 0)',
        );

        Schema::create('fee_payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee_payment_id');
            $table->unsignedBigInteger('fee_invoice_id');
            $table->unsignedBigInteger('fee_refund_id')->nullable();
            $table->unsignedBigInteger('reverses_allocation_id')->nullable();
            $table->string('allocation_type', 24);
            $table->bigInteger('amount_minor');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['fee_payment_id', 'institution_id'], 'fee_payment_allocations_payment_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_payments')->restrictOnDelete();
            $table->foreign(['fee_invoice_id', 'institution_id'], 'fee_payment_allocations_invoice_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_invoices')->restrictOnDelete();
            $table->foreign(['fee_refund_id', 'institution_id'], 'fee_payment_allocations_refund_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_refunds')->restrictOnDelete();
            $table->foreign(
                ['reverses_allocation_id', 'institution_id'],
                'fee_payment_allocations_reversal_fk',
            )->references(['id', 'institution_id'])->on('fee_payment_allocations')->restrictOnDelete();
            $table->index(['institution_id', 'fee_invoice_id', 'created_at']);
            $table->index(['institution_id', 'fee_payment_id', 'allocation_type']);
        });
        DB::statement(
            "ALTER TABLE fee_payment_allocations ADD CONSTRAINT fee_payment_allocations_shape_check
             CHECK (
                 (allocation_type IN ('payment', 'credit') AND amount_minor > 0
                     AND fee_refund_id IS NULL AND reverses_allocation_id IS NULL)
                 OR (allocation_type = 'refund_reversal' AND amount_minor < 0
                     AND fee_refund_id IS NOT NULL AND reverses_allocation_id IS NOT NULL)
             )",
        );

        Schema::create('fee_student_credit_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('fee_payment_id');
            $table->unsignedBigInteger('fee_invoice_id')->nullable();
            $table->unsignedBigInteger('fee_refund_id')->nullable();
            $table->string('entry_type', 24);
            $table->bigInteger('amount_minor');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->foreign(['student_id', 'institution_id'], 'fee_student_credit_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->foreign(['fee_payment_id', 'institution_id'], 'fee_student_credit_payment_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_payments')->restrictOnDelete();
            $table->foreign(['fee_invoice_id', 'institution_id'], 'fee_student_credit_invoice_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_invoices')->restrictOnDelete();
            $table->foreign(['fee_refund_id', 'institution_id'], 'fee_student_credit_refund_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_refunds')->restrictOnDelete();
            $table->index(['institution_id', 'student_id', 'created_at']);
            $table->index(['institution_id', 'fee_payment_id']);
        });
        DB::statement(
            "ALTER TABLE fee_student_credit_ledger ADD CONSTRAINT fee_student_credit_shape_check
             CHECK (
                 (entry_type = 'surplus' AND amount_minor > 0 AND fee_invoice_id IS NULL AND fee_refund_id IS NULL)
                 OR (entry_type = 'applied' AND amount_minor < 0 AND fee_invoice_id IS NOT NULL AND fee_refund_id IS NULL)
                 OR (entry_type = 'application_reversal' AND amount_minor > 0
                     AND fee_invoice_id IS NOT NULL AND fee_refund_id IS NOT NULL)
                 OR (entry_type = 'refund' AND amount_minor < 0 AND fee_invoice_id IS NULL AND fee_refund_id IS NOT NULL)
             )",
        );

        Schema::create('fee_scholarship_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_scholarship_id');
            $table->unsignedBigInteger('fee_invoice_id');
            $table->unsignedBigInteger('amount_minor');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['student_scholarship_id', 'fee_invoice_id']);
            $table->foreign(
                ['student_scholarship_id', 'institution_id'],
                'fee_scholarship_allocations_scholarship_tenant_fk',
            )->references(['id', 'institution_id'])->on('student_scholarships')->restrictOnDelete();
            $table->foreign(['fee_invoice_id', 'institution_id'], 'fee_scholarship_allocations_invoice_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_invoices')->restrictOnDelete();
        });
        DB::statement(
            'ALTER TABLE fee_scholarship_allocations ADD CONSTRAINT fee_scholarship_allocations_amount_check
             CHECK (amount_minor > 0)',
        );

        Schema::create('fee_invoice_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee_invoice_id');
            $table->string('adjustment_type', 24);
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->date('previous_due_date')->nullable();
            $table->date('new_due_date')->nullable();
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->foreign(['fee_invoice_id', 'institution_id'], 'fee_invoice_adjustments_invoice_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_invoices')->restrictOnDelete();
            $table->index(['institution_id', 'fee_invoice_id', 'created_at']);
        });
        DB::statement(
            "ALTER TABLE fee_invoice_adjustments ADD CONSTRAINT fee_invoice_adjustments_shape_check
             CHECK (
                 (adjustment_type IN ('discount', 'waiver', 'late_fee_waiver')
                     AND amount_minor > 0 AND previous_due_date IS NULL AND new_due_date IS NULL)
                 OR (adjustment_type = 'deadline_extension' AND amount_minor IS NULL
                     AND previous_due_date IS NOT NULL AND new_due_date > previous_due_date)
             )",
        );

        Schema::create('fee_receipts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee_payment_id');
            $table->string('receipt_number', 80);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('BDT');
            $table->json('snapshot');
            $table->timestampTz('issued_at');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('issued');
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['fee_payment_id']);
            $table->unique(['institution_id', 'receipt_number']);
            $table->unique(['id', 'institution_id']);
            $table->foreign(['fee_payment_id', 'institution_id'], 'fee_receipts_payment_tenant_fk')
                ->references(['id', 'institution_id'])->on('fee_payments')->restrictOnDelete();
            $table->index(['institution_id', 'issued_at']);
        });
        DB::statement(
            "ALTER TABLE fee_receipts ADD CONSTRAINT fee_receipts_status_check
             CHECK (status IN ('issued', 'cancelled'))",
        );
        DB::statement(
            'ALTER TABLE fee_receipts ADD CONSTRAINT fee_receipts_amount_check
             CHECK (amount_minor > 0 AND currency = \'BDT\')',
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fee_receipts DROP CONSTRAINT fee_receipts_amount_check');
        DB::statement('ALTER TABLE fee_receipts DROP CONSTRAINT fee_receipts_status_check');
        Schema::dropIfExists('fee_receipts');
        DB::statement('ALTER TABLE fee_invoice_adjustments DROP CONSTRAINT fee_invoice_adjustments_shape_check');
        Schema::dropIfExists('fee_invoice_adjustments');
        DB::statement('ALTER TABLE fee_scholarship_allocations DROP CONSTRAINT fee_scholarship_allocations_amount_check');
        Schema::dropIfExists('fee_scholarship_allocations');
        DB::statement('ALTER TABLE fee_student_credit_ledger DROP CONSTRAINT fee_student_credit_shape_check');
        Schema::dropIfExists('fee_student_credit_ledger');
        DB::statement('ALTER TABLE fee_payment_allocations DROP CONSTRAINT fee_payment_allocations_shape_check');
        Schema::dropIfExists('fee_payment_allocations');
        DB::statement('ALTER TABLE fee_refunds DROP CONSTRAINT fee_refunds_amount_check');
        DB::statement('ALTER TABLE fee_refunds DROP CONSTRAINT fee_refunds_status_check');
        Schema::dropIfExists('fee_refunds');
        DB::statement('ALTER TABLE fee_payments DROP CONSTRAINT fee_payments_amounts_check');
        DB::statement('ALTER TABLE fee_payments DROP CONSTRAINT fee_payments_status_check');
        DB::statement('ALTER TABLE fee_payments DROP CONSTRAINT fee_payments_method_check');
        Schema::dropIfExists('fee_payment_targets');
        Schema::dropIfExists('fee_payments');
        DB::statement('ALTER TABLE fee_invoices DROP CONSTRAINT fee_invoices_status_check');
        DB::statement('ALTER TABLE fee_invoices DROP CONSTRAINT fee_invoices_amounts_check');
        Schema::dropIfExists('fee_invoices');
        DB::statement('ALTER TABLE fee_assignments DROP CONSTRAINT fee_assignments_amounts_check');
        DB::statement('ALTER TABLE fee_assignments DROP CONSTRAINT fee_assignments_target_check');
        DB::statement('DROP INDEX IF EXISTS fee_assignments_active_target_unique');
        Schema::dropIfExists('fee_assignments');
        DB::statement('ALTER TABLE fee_categories DROP CONSTRAINT fee_categories_values_check');
        DB::statement('ALTER TABLE fee_categories DROP CONSTRAINT fee_categories_frequency_check');
        Schema::dropIfExists('fee_categories');
    }
};
