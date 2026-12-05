<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_classes', function (Blueprint $table): void {
            $table->unsignedInteger('capacity')->nullable();
        });
        Schema::table('academic_sections', function (Blueprint $table): void {
            $table->unsignedInteger('capacity')->nullable();
        });

        Schema::create('academic_departments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('name', 120);
            $table->string('name_bn', 120)->nullable();
            $table->timestampsTz();
            $table->unique(['institution_id', 'code']);
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
        });

        Schema::create('academic_subjects', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('name_bn', 120)->nullable();
            $table->string('subject_type', 20)->default('compulsory');
            $table->decimal('credit_hours', 5, 2)->nullable();
            $table->timestampsTz();
            $table->unique(['institution_id', 'code']);
            $table->unique(['id', 'institution_id']);
            $table->foreign(['department_id', 'institution_id'], 'academic_subjects_department_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_departments')
                ->restrictOnDelete();
            $table->index(['institution_id', 'name']);
        });

        Schema::create('academic_class_subjects', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('subject_id');
            $table->boolean('is_compulsory')->default(true);
            $table->decimal('credit_hours', 5, 2)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestampsTz();
            $table->foreign(['academic_session_id', 'institution_id'], 'academic_class_subjects_session_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_sessions')
                ->restrictOnDelete();
            $table->foreign(['class_id', 'institution_id'], 'academic_class_subjects_class_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_classes')
                ->cascadeOnDelete();
            $table->foreign(['subject_id', 'institution_id'], 'academic_class_subjects_subject_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_subjects')
                ->restrictOnDelete();
            $table->index(['institution_id', 'academic_session_id', 'class_id', 'ends_on']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX academic_class_subjects_active_unique
             ON academic_class_subjects (institution_id, academic_session_id, class_id, subject_id)
             WHERE ends_on IS NULL',
        );

        Schema::create('academic_class_teacher_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('section_id')->nullable();
            $table->unsignedBigInteger('employee_id');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->foreign(['academic_session_id', 'institution_id'], 'class_teacher_session_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_sessions')
                ->restrictOnDelete();
            $table->foreign(['class_id', 'institution_id'], 'class_teacher_class_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_classes')
                ->restrictOnDelete();
            $table->foreign(['section_id', 'institution_id', 'class_id'], 'class_teacher_section_class_fk')
                ->references(['id', 'institution_id', 'class_id'])
                ->on('academic_sections')
                ->restrictOnDelete();
            $table->foreign(['employee_id', 'institution_id'], 'class_teacher_employee_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('employees')
                ->restrictOnDelete();
            $table->index(['institution_id', 'academic_session_id', 'class_id', 'section_id']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX academic_class_teacher_current_unique
             ON academic_class_teacher_assignments (
                 institution_id,
                 academic_session_id,
                 class_id,
                 COALESCE(section_id, 0)
             )
             WHERE ends_on IS NULL',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS academic_class_teacher_current_unique');
        DB::statement('DROP INDEX IF EXISTS academic_class_subjects_active_unique');
        Schema::dropIfExists('academic_class_teacher_assignments');
        Schema::dropIfExists('academic_class_subjects');
        Schema::dropIfExists('academic_subjects');
        Schema::dropIfExists('academic_departments');
        Schema::table('academic_sections', function (Blueprint $table): void {
            $table->dropColumn('capacity');
        });
        Schema::table('academic_classes', function (Blueprint $table): void {
            $table->dropColumn('capacity');
        });
    }
};
