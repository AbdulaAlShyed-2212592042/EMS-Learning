<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->unique(
                ['id', 'institution_id', 'student_id'],
                'student_enrollments_identity_tenant_student_unique',
            );
        });

        Schema::table('student_documents', function (Blueprint $table): void {
            $table->unique(
                ['id', 'institution_id', 'student_id'],
                'student_documents_identity_tenant_student_unique',
            );
        });

        Schema::create('student_academic_decisions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('source_enrollment_id');
            $table->unsignedBigInteger('target_enrollment_id');
            $table->string('decision', 20);
            $table->string('academic_result', 20);
            $table->string('reason', 500);
            $table->date('effective_on');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['source_enrollment_id']);
            $table->unique(['target_enrollment_id']);
            $table->unique(['id', 'institution_id']);
            $table->foreign(['student_id', 'institution_id'], 'student_academic_decisions_student_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->restrictOnDelete();
            $table->foreign(
                ['source_enrollment_id', 'institution_id', 'student_id'],
                'student_academic_decisions_source_enrollment_fk',
            )->references(['id', 'institution_id', 'student_id'])
                ->on('student_enrollments')
                ->restrictOnDelete();
            $table->foreign(
                ['target_enrollment_id', 'institution_id', 'student_id'],
                'student_academic_decisions_target_enrollment_fk',
            )->references(['id', 'institution_id', 'student_id'])
                ->on('student_enrollments')
                ->restrictOnDelete();
            $table->index(['institution_id', 'decision', 'effective_on']);
        });
        DB::statement(
            "ALTER TABLE student_academic_decisions
             ADD CONSTRAINT student_academic_decisions_decision_check CHECK (decision IN ('promoted', 'repeated'))",
        );
        DB::statement(
            "ALTER TABLE student_academic_decisions
             ADD CONSTRAINT student_academic_decisions_result_check
             CHECK (academic_result IN ('passed', 'failed', 'not_assessed'))",
        );

        Schema::create('student_failed_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_academic_decision_id');
            $table->string('subject_name', 160);
            $table->string('assessment_name', 160);
            $table->decimal('marks_obtained', 7, 2)->nullable();
            $table->decimal('marks_total', 7, 2)->nullable();
            $table->timestampsTz();
            $table->foreign(
                ['student_academic_decision_id', 'institution_id'],
                'student_failed_subjects_decision_tenant_fk',
            )->references(['id', 'institution_id'])
                ->on('student_academic_decisions')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'student_academic_decision_id']);
        });
        DB::statement(
            'ALTER TABLE student_failed_subjects
             ADD CONSTRAINT student_failed_subjects_marks_check
             CHECK (
                 (marks_obtained IS NULL AND marks_total IS NULL)
                 OR (marks_obtained IS NOT NULL AND marks_total IS NOT NULL
                     AND marks_obtained >= 0 AND marks_total > 0 AND marks_obtained <= marks_total)
             )',
        );

        Schema::create('student_previous_school_records', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->string('institution_name', 255);
            $table->string('class_name', 120);
            $table->string('academic_year', 100)->nullable();
            $table->string('examination_name', 160)->nullable();
            $table->string('result', 160)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['student_id', 'institution_id'], 'student_previous_school_student_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->restrictOnDelete();
            $table->foreign(
                ['document_id', 'institution_id', 'student_id'],
                'student_previous_school_document_fk',
            )->references(['id', 'institution_id', 'student_id'])
                ->on('student_documents')
                ->restrictOnDelete();
            $table->index(['institution_id', 'student_id', 'created_at']);
        });

        Schema::create('student_scholarships', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->string('name', 160);
            $table->string('type', 20);
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->char('currency', 3)->default('BDT');
            $table->date('effective_from');
            $table->date('expires_on')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('reason', 500);
            $table->string('decision_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['student_id', 'institution_id'], 'student_scholarships_student_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->restrictOnDelete();
            $table->foreign(
                ['academic_session_id', 'institution_id'],
                'student_scholarships_session_tenant_fk',
            )->references(['id', 'institution_id'])
                ->on('academic_sessions')
                ->restrictOnDelete();
            $table->index(['institution_id', 'status', 'academic_session_id']);
            $table->index(['institution_id', 'student_id', 'effective_from']);
        });
        DB::statement(
            "ALTER TABLE student_scholarships
             ADD CONSTRAINT student_scholarships_type_check CHECK (type IN ('merit', 'need_based', 'other'))",
        );
        DB::statement(
            "ALTER TABLE student_scholarships
             ADD CONSTRAINT student_scholarships_status_check CHECK (status IN ('pending', 'approved', 'rejected'))",
        );
        DB::statement(
            'ALTER TABLE student_scholarships
             ADD CONSTRAINT student_scholarships_value_check
             CHECK (
                 (amount_minor IS NOT NULL AND amount_minor > 0 AND percentage IS NULL)
                 OR (amount_minor IS NULL AND percentage IS NOT NULL AND percentage > 0 AND percentage <= 100)
             )',
        );
        DB::statement(
            'ALTER TABLE student_scholarships
             ADD CONSTRAINT student_scholarships_dates_check
             CHECK (expires_on IS NULL OR expires_on >= effective_from)',
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE student_scholarships DROP CONSTRAINT student_scholarships_dates_check');
        DB::statement('ALTER TABLE student_scholarships DROP CONSTRAINT student_scholarships_value_check');
        DB::statement('ALTER TABLE student_scholarships DROP CONSTRAINT student_scholarships_status_check');
        DB::statement('ALTER TABLE student_scholarships DROP CONSTRAINT student_scholarships_type_check');
        Schema::dropIfExists('student_scholarships');
        Schema::dropIfExists('student_previous_school_records');
        DB::statement('ALTER TABLE student_failed_subjects DROP CONSTRAINT student_failed_subjects_marks_check');
        Schema::dropIfExists('student_failed_subjects');
        DB::statement('ALTER TABLE student_academic_decisions DROP CONSTRAINT student_academic_decisions_result_check');
        DB::statement('ALTER TABLE student_academic_decisions DROP CONSTRAINT student_academic_decisions_decision_check');
        Schema::dropIfExists('student_academic_decisions');
        Schema::table('student_documents', function (Blueprint $table): void {
            $table->dropUnique('student_documents_identity_tenant_student_unique');
        });
        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->dropUnique('student_enrollments_identity_tenant_student_unique');
        });
    }
};
