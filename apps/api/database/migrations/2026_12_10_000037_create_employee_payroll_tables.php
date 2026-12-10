<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_salary_profiles', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->bigInteger('monthly_salary_minor');
            $table->string('currency', 3)->default('BDT');
            $table->date('effective_from');
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->foreign(['employee_id', 'institution_id'], 'salary_profile_employee_tenant_fk')
                ->references(['id', 'institution_id'])->on('employees')->cascadeOnDelete();
            $table->index(['institution_id', 'employee_id', 'effective_from']);
        });
        DB::statement('ALTER TABLE employee_salary_profiles ADD CONSTRAINT employee_salary_positive CHECK (monthly_salary_minor >= 0)');
        DB::statement('CREATE UNIQUE INDEX employee_salary_active_unique ON employee_salary_profiles (institution_id, employee_id) WHERE status = \'active\'');

        Schema::create('employee_payroll_entries', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->string('period_month', 7);
            $table->bigInteger('base_salary_minor');
            $table->bigInteger('allowances_minor')->default(0);
            $table->bigInteger('bonus_minor')->default(0);
            $table->bigInteger('deductions_minor')->default(0);
            $table->bigInteger('net_salary_minor');
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['employee_id', 'institution_id'], 'payroll_entry_employee_tenant_fk')
                ->references(['id', 'institution_id'])->on('employees')->cascadeOnDelete();
            $table->unique(['institution_id', 'employee_id', 'period_month']);
            $table->index(['institution_id', 'period_month', 'status']);
        });
        DB::statement('ALTER TABLE employee_payroll_entries ADD CONSTRAINT payroll_nonnegative CHECK (
            base_salary_minor >= 0 AND allowances_minor >= 0 AND bonus_minor >= 0 AND deductions_minor >= 0 AND net_salary_minor >= 0
        )');
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_payroll_entries');
        Schema::dropIfExists('employee_salary_profiles');
    }
};
