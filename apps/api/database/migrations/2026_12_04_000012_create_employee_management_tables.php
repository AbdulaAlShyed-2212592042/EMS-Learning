<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('employee_number', 50);
            $table->string('employee_type', 20);
            $table->string('full_name', 255);
            $table->string('full_name_bn', 255)->nullable();
            $table->string('gender', 20)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('address', 1000)->nullable();
            $table->string('department', 120)->nullable();
            $table->string('designation', 120);
            $table->string('employment_type', 30);
            $table->date('joined_on');
            $table->string('status', 20)->default('active');
            $table->string('photo_path')->nullable();
            $table->timestampsTz();
            $table->unique(['institution_id', 'employee_number']);
            $table->unique(['id', 'institution_id']);
            $table->unique(['institution_id', 'user_id']);
            $table->index(['institution_id', 'status', 'full_name']);
            $table->index(['institution_id', 'employee_type', 'department']);
            $table->foreign(['institution_id', 'user_id'], 'employees_membership_tenant_fk')
                ->references(['institution_id', 'user_id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('employee_employment_history', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->string('department', 120)->nullable();
            $table->string('designation', 120);
            $table->string('employment_type', 30);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->foreign(['employee_id', 'institution_id'], 'employee_employment_history_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('employees')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'employee_id', 'starts_on']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX employee_employment_history_current_unique
             ON employee_employment_history (employee_id)
             WHERE ends_on IS NULL',
        );

        Schema::create('employee_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->date('effective_on');
            $table->string('reason', 1000);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->foreign(['employee_id', 'institution_id'], 'employee_status_history_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('employees')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'employee_id', 'occurred_at']);
        });

        Schema::create('employee_qualifications', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->string('qualification', 160);
            $table->string('field_of_study', 160)->nullable();
            $table->string('institution_name', 180)->nullable();
            $table->unsignedSmallInteger('year_completed')->nullable();
            $table->string('result', 80)->nullable();
            $table->timestampsTz();
            $table->foreign(['employee_id', 'institution_id'], 'employee_qualifications_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('employees')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'employee_id']);
        });

        Schema::create('employee_teaching_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('section_id')->nullable();
            $table->string('subject_name', 120);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->foreign(['employee_id', 'institution_id'], 'employee_assignments_employee_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('employees')
                ->cascadeOnDelete();
            $table->foreign(['academic_session_id', 'institution_id'], 'employee_assignments_session_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_sessions')
                ->restrictOnDelete();
            $table->foreign(['class_id', 'institution_id'], 'employee_assignments_class_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_classes')
                ->restrictOnDelete();
            $table->foreign(['section_id', 'institution_id', 'class_id'], 'employee_assignments_section_class_fk')
                ->references(['id', 'institution_id', 'class_id'])
                ->on('academic_sections')
                ->restrictOnDelete();
            $table->index(['institution_id', 'employee_id', 'academic_session_id', 'ends_on']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX employee_teaching_assignments_active_unique
             ON employee_teaching_assignments (
                 institution_id,
                 employee_id,
                 academic_session_id,
                 class_id,
                 COALESCE(section_id, 0),
                 LOWER(subject_name)
             )
             WHERE ends_on IS NULL',
        );

        Schema::create('employee_documents', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->string('category', 40);
            $table->string('original_name', 255);
            $table->string('storage_path', 500);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('byte_size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->foreign(['employee_id', 'institution_id'], 'employee_documents_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('employees')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'employee_id', 'created_at']);
        });

        Schema::create('employee_leave_applications', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->string('leave_type', 30);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason', 2000);
            $table->string('status', 20)->default('pending');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_reason', 1000)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['employee_id', 'institution_id'], 'employee_leave_employee_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('employees')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'status', 'starts_on']);
            $table->index(['institution_id', 'employee_id', 'starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_leave_applications');
        Schema::dropIfExists('employee_documents');
        DB::statement('DROP INDEX IF EXISTS employee_teaching_assignments_active_unique');
        Schema::dropIfExists('employee_teaching_assignments');
        Schema::dropIfExists('employee_qualifications');
        Schema::dropIfExists('employee_status_history');
        DB::statement('DROP INDEX IF EXISTS employee_employment_history_current_unique');
        Schema::dropIfExists('employee_employment_history');
        Schema::dropIfExists('employees');
    }
};
