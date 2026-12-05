<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_routines', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('section_id')->nullable();
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedSmallInteger('day_of_week');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['academic_session_id', 'institution_id'], 'class_routines_session_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_sessions')->restrictOnDelete();
            $table->foreign(['class_id', 'institution_id'], 'class_routines_class_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_classes')->restrictOnDelete();
            $table->foreign(['section_id', 'institution_id', 'class_id'], 'class_routines_section_tenant_fk')
                ->references(['id', 'institution_id', 'class_id'])->on('academic_sections')->restrictOnDelete();
            $table->foreign(['subject_id', 'institution_id'], 'class_routines_subject_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_subjects')->restrictOnDelete();
            $table->foreign(['employee_id', 'institution_id'], 'class_routines_employee_tenant_fk')
                ->references(['id', 'institution_id'])->on('employees')->restrictOnDelete();
            $table->index(['institution_id', 'academic_session_id', 'class_id', 'day_of_week', 'status']);
        });
        DB::statement("ALTER TABLE class_routines ADD CONSTRAINT class_routines_status_check CHECK (status IN ('active', 'inactive'))");
        DB::statement("ALTER TABLE class_routines ADD CONSTRAINT class_routines_day_check CHECK (day_of_week BETWEEN 1 AND 7)");
        DB::statement("ALTER TABLE class_routines ADD CONSTRAINT class_routines_time_check CHECK (ends_at > starts_at)");
        DB::statement(
            'CREATE UNIQUE INDEX class_routines_slot_unique
             ON class_routines (institution_id, academic_session_id, class_id, COALESCE(section_id, 0), day_of_week, starts_at)
             WHERE status = \'active\'',
        );

        Schema::create('classroom_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('section_id')->nullable();
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->date('assigned_on');
            $table->date('due_on');
            $table->string('status', 20)->default('published');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['academic_session_id', 'institution_id'], 'classroom_assignments_session_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_sessions')->restrictOnDelete();
            $table->foreign(['class_id', 'institution_id'], 'classroom_assignments_class_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_classes')->restrictOnDelete();
            $table->foreign(['section_id', 'institution_id', 'class_id'], 'classroom_assignments_section_tenant_fk')
                ->references(['id', 'institution_id', 'class_id'])->on('academic_sections')->restrictOnDelete();
            $table->foreign(['subject_id', 'institution_id'], 'classroom_assignments_subject_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_subjects')->restrictOnDelete();
            $table->foreign(['employee_id', 'institution_id'], 'classroom_assignments_employee_tenant_fk')
                ->references(['id', 'institution_id'])->on('employees')->restrictOnDelete();
            $table->index(['institution_id', 'academic_session_id', 'class_id', 'status', 'due_on']);
        });
        DB::statement("ALTER TABLE classroom_assignments ADD CONSTRAINT classroom_assignments_status_check CHECK (status IN ('draft', 'published', 'closed'))");
        DB::statement("ALTER TABLE classroom_assignments ADD CONSTRAINT classroom_assignments_dates_check CHECK (due_on >= assigned_on)");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE classroom_assignments DROP CONSTRAINT classroom_assignments_dates_check");
        DB::statement("ALTER TABLE classroom_assignments DROP CONSTRAINT classroom_assignments_status_check");
        Schema::dropIfExists('classroom_assignments');
        DB::statement('DROP INDEX IF EXISTS class_routines_slot_unique');
        DB::statement("ALTER TABLE class_routines DROP CONSTRAINT class_routines_time_check");
        DB::statement("ALTER TABLE class_routines DROP CONSTRAINT class_routines_day_check");
        DB::statement("ALTER TABLE class_routines DROP CONSTRAINT class_routines_status_check");
        Schema::dropIfExists('class_routines');
    }
};
