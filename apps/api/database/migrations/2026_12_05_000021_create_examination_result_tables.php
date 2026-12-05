<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examinations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('academic_session_id')->nullable();
            $table->string('name', 160);
            $table->string('exam_type', 40);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('draft');
            $table->text('instructions')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['academic_year_id', 'institution_id'], 'examinations_year_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['academic_session_id', 'academic_year_id', 'institution_id'], 'examinations_session_tenant_fk')
                ->references(['id', 'academic_year_id', 'institution_id'])->on('academic_sessions')->restrictOnDelete();
            $table->index(['institution_id', 'academic_year_id', 'status', 'starts_on']);
        });
        DB::statement("ALTER TABLE examinations ADD CONSTRAINT examinations_status_check CHECK (status IN ('draft', 'active', 'inactive', 'completed'))");
        DB::statement("ALTER TABLE examinations ADD CONSTRAINT examinations_dates_check CHECK (ends_on >= starts_on)");

        Schema::create('examination_subjects', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('examination_id');
            $table->unsignedBigInteger('academic_class_id');
            $table->unsignedBigInteger('academic_section_id')->nullable();
            $table->unsignedBigInteger('subject_id');
            $table->decimal('full_marks', 8, 2);
            $table->decimal('pass_marks', 8, 2);
            $table->decimal('theory_marks', 8, 2)->nullable();
            $table->decimal('practical_marks', 8, 2)->nullable();
            $table->decimal('internal_marks', 8, 2)->nullable();
            $table->boolean('is_compulsory')->default(true);
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['examination_id', 'institution_id'], 'examination_subjects_exam_tenant_fk')
                ->references(['id', 'institution_id'])->on('examinations')->cascadeOnDelete();
            $table->foreign(['academic_class_id', 'institution_id'], 'examination_subjects_class_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_classes')->restrictOnDelete();
            $table->foreign(['academic_section_id', 'institution_id', 'academic_class_id'], 'examination_subjects_section_tenant_fk')
                ->references(['id', 'institution_id', 'class_id'])->on('academic_sections')->restrictOnDelete();
            $table->foreign(['subject_id', 'institution_id'], 'examination_subjects_subject_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_subjects')->restrictOnDelete();
            $table->index(['institution_id', 'examination_id', 'academic_class_id']);
        });
        DB::statement(
            'ALTER TABLE examination_subjects
             ADD CONSTRAINT examination_subjects_marks_check
             CHECK (
                 full_marks > 0
                 AND pass_marks >= 0
                 AND pass_marks <= full_marks
                 AND (theory_marks IS NULL OR theory_marks >= 0)
                 AND (practical_marks IS NULL OR practical_marks >= 0)
                 AND (internal_marks IS NULL OR internal_marks >= 0)
                 AND COALESCE(theory_marks, 0) + COALESCE(practical_marks, 0) + COALESCE(internal_marks, 0) <= full_marks
             )',
        );

        Schema::create('examination_schedules', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('examination_id');
            $table->unsignedBigInteger('examination_subject_id');
            $table->unsignedBigInteger('academic_class_id');
            $table->unsignedBigInteger('academic_section_id')->nullable();
            $table->date('exam_date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('venue', 255)->nullable();
            $table->text('instructions')->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['examination_id', 'institution_id'], 'examination_schedules_exam_tenant_fk')
                ->references(['id', 'institution_id'])->on('examinations')->cascadeOnDelete();
            $table->foreign(['examination_subject_id', 'institution_id'], 'examination_schedules_subject_tenant_fk')
                ->references(['id', 'institution_id'])->on('examination_subjects')->cascadeOnDelete();
            $table->foreign(['academic_class_id', 'institution_id'], 'examination_schedules_class_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_classes')->restrictOnDelete();
            $table->index(['institution_id', 'examination_id', 'exam_date']);
        });
        DB::statement("ALTER TABLE examination_schedules ADD CONSTRAINT examination_schedules_status_check CHECK (status IN ('scheduled', 'completed', 'cancelled'))");
        DB::statement("ALTER TABLE examination_schedules ADD CONSTRAINT examination_schedules_time_check CHECK (ends_at > starts_at)");

        Schema::create('grading_systems', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->decimal('pass_percentage', 5, 2)->default(40);
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->unique(['institution_id', 'name']);
            $table->index(['institution_id', 'is_default', 'status']);
        });
        DB::statement("ALTER TABLE grading_systems ADD CONSTRAINT grading_systems_pass_check CHECK (pass_percentage >= 0 AND pass_percentage <= 100)");

        Schema::create('grading_ranges', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('grading_system_id');
            $table->decimal('min_percentage', 5, 2);
            $table->decimal('max_percentage', 5, 2);
            $table->string('letter_grade', 20);
            $table->decimal('grade_point', 4, 2);
            $table->boolean('is_pass')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['grading_system_id', 'institution_id'], 'grading_ranges_system_tenant_fk')
                ->references(['id', 'institution_id'])->on('grading_systems')->cascadeOnDelete();
            $table->index(['institution_id', 'grading_system_id', 'sort_order']);
        });
        DB::statement(
            'ALTER TABLE grading_ranges
             ADD CONSTRAINT grading_ranges_percent_check
             CHECK (min_percentage >= 0 AND max_percentage <= 100 AND max_percentage >= min_percentage
                    AND grade_point >= 0)',
        );

        Schema::create('student_examination_marks', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('examination_id');
            $table->unsignedBigInteger('examination_subject_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('student_enrollment_id');
            $table->decimal('marks_obtained', 8, 2)->nullable();
            $table->string('result_status', 20)->default('present');
            $table->text('remarks')->nullable();
            $table->string('workflow_status', 20)->default('draft');
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestampsTz();
            $table->unique(['examination_subject_id', 'student_id'], 'student_exam_marks_unique');
            $table->unique(['id', 'institution_id']);
            $table->foreign(['examination_id', 'institution_id'], 'student_exam_marks_exam_tenant_fk')
                ->references(['id', 'institution_id'])->on('examinations')->cascadeOnDelete();
            $table->foreign(['examination_subject_id', 'institution_id'], 'student_exam_marks_subject_tenant_fk')
                ->references(['id', 'institution_id'])->on('examination_subjects')->cascadeOnDelete();
            $table->foreign(['student_id', 'institution_id'], 'student_exam_marks_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->foreign(['student_enrollment_id', 'institution_id', 'student_id'], 'student_exam_marks_enrollment_tenant_fk')
                ->references(['id', 'institution_id', 'student_id'])->on('student_enrollments')->restrictOnDelete();
            $table->index(['institution_id', 'examination_id', 'workflow_status']);
        });
        DB::statement("ALTER TABLE student_examination_marks ADD CONSTRAINT student_exam_marks_result_status_check CHECK (result_status IN ('present', 'absent', 'exempt'))");
        DB::statement("ALTER TABLE student_examination_marks ADD CONSTRAINT student_exam_marks_workflow_check CHECK (workflow_status IN ('draft', 'submitted', 'approved', 'rejected'))");
        DB::statement(
            'ALTER TABLE student_examination_marks
             ADD CONSTRAINT student_exam_marks_marks_check
             CHECK (
                 (result_status = \'present\' AND marks_obtained IS NOT NULL)
                 OR (result_status IN (\'absent\', \'exempt\') AND marks_obtained IS NULL)
             )',
        );

        Schema::create('student_examination_results', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('examination_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('student_enrollment_id');
            $table->unsignedBigInteger('grading_system_id')->nullable();
            $table->decimal('total_obtained', 10, 2)->default(0);
            $table->decimal('total_full_marks', 10, 2)->default(0);
            $table->decimal('percentage', 5, 2)->default(0);
            $table->decimal('gpa', 4, 2)->nullable();
            $table->string('overall_grade', 20)->nullable();
            $table->string('result_status', 20)->default('draft');
            $table->string('pass_fail_status', 20)->default('pending');
            $table->timestampTz('calculated_at')->nullable();
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['examination_id', 'student_id'], 'student_examination_results_unique');
            $table->unique(['id', 'institution_id']);
            $table->foreign(['examination_id', 'institution_id'], 'student_exam_results_exam_tenant_fk')
                ->references(['id', 'institution_id'])->on('examinations')->cascadeOnDelete();
            $table->foreign(['student_id', 'institution_id'], 'student_exam_results_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->foreign(['student_enrollment_id', 'institution_id', 'student_id'], 'student_exam_results_enrollment_tenant_fk')
                ->references(['id', 'institution_id', 'student_id'])->on('student_enrollments')->restrictOnDelete();
            $table->foreign(['grading_system_id', 'institution_id'], 'student_exam_results_grading_tenant_fk')
                ->references(['id', 'institution_id'])->on('grading_systems')->restrictOnDelete();
            $table->index(['institution_id', 'examination_id', 'result_status', 'pass_fail_status']);
        });
        DB::statement("ALTER TABLE student_examination_results ADD CONSTRAINT student_exam_results_status_check CHECK (result_status IN ('draft', 'calculated', 'published', 'revised'))");
        DB::statement("ALTER TABLE student_examination_results ADD CONSTRAINT student_exam_results_pass_check CHECK (pass_fail_status IN ('pending', 'passed', 'failed', 'exception'))");

        Schema::create('student_examination_result_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('result_id');
            $table->unsignedBigInteger('examination_subject_id');
            $table->decimal('marks_obtained', 8, 2)->nullable();
            $table->decimal('full_marks', 8, 2);
            $table->decimal('percentage', 5, 2)->nullable();
            $table->string('letter_grade', 20)->nullable();
            $table->decimal('grade_point', 4, 2)->nullable();
            $table->string('result_status', 20);
            $table->boolean('is_compulsory')->default(true);
            $table->timestampsTz();
            $table->unique(['result_id', 'examination_subject_id'], 'student_exam_result_subject_unique');
            $table->foreign(['result_id', 'institution_id'], 'student_exam_result_subject_result_fk')
                ->references(['id', 'institution_id'])->on('student_examination_results')->cascadeOnDelete();
            $table->foreign(['examination_subject_id', 'institution_id'], 'student_exam_result_subject_exam_subject_fk')
                ->references(['id', 'institution_id'])->on('examination_subjects')->restrictOnDelete();
            $table->index(['institution_id', 'result_id']);
        });
        DB::statement("ALTER TABLE student_examination_result_subjects ADD CONSTRAINT student_exam_result_subject_status_check CHECK (result_status IN ('passed', 'failed', 'absent', 'exempt'))");

        Schema::create('student_examination_result_revisions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('result_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->jsonb('previous_snapshot');
            $table->jsonb('corrected_snapshot');
            $table->timestampsTz();
            $table->foreign(['result_id', 'institution_id'], 'student_exam_result_revisions_result_fk')
                ->references(['id', 'institution_id'])->on('student_examination_results')->cascadeOnDelete();
            $table->index(['institution_id', 'result_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_examination_result_revisions');
        DB::statement('ALTER TABLE student_examination_result_subjects DROP CONSTRAINT student_exam_result_subject_status_check');
        Schema::dropIfExists('student_examination_result_subjects');
        DB::statement('ALTER TABLE student_examination_results DROP CONSTRAINT student_exam_results_pass_check');
        DB::statement('ALTER TABLE student_examination_results DROP CONSTRAINT student_exam_results_status_check');
        Schema::dropIfExists('student_examination_results');
        DB::statement('ALTER TABLE student_examination_marks DROP CONSTRAINT student_exam_marks_marks_check');
        DB::statement('ALTER TABLE student_examination_marks DROP CONSTRAINT student_exam_marks_workflow_check');
        DB::statement('ALTER TABLE student_examination_marks DROP CONSTRAINT student_exam_marks_result_status_check');
        Schema::dropIfExists('student_examination_marks');
        DB::statement('ALTER TABLE grading_ranges DROP CONSTRAINT grading_ranges_percent_check');
        Schema::dropIfExists('grading_ranges');
        DB::statement('ALTER TABLE grading_systems DROP CONSTRAINT grading_systems_pass_check');
        Schema::dropIfExists('grading_systems');
        DB::statement('ALTER TABLE examination_schedules DROP CONSTRAINT examination_schedules_time_check');
        DB::statement('ALTER TABLE examination_schedules DROP CONSTRAINT examination_schedules_status_check');
        Schema::dropIfExists('examination_schedules');
        DB::statement('ALTER TABLE examination_subjects DROP CONSTRAINT examination_subjects_marks_check');
        Schema::dropIfExists('examination_subjects');
        DB::statement('ALTER TABLE examinations DROP CONSTRAINT examinations_dates_check');
        DB::statement('ALTER TABLE examinations DROP CONSTRAINT examinations_status_check');
        Schema::dropIfExists('examinations');
    }
};
