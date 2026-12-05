<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('planned');
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
        });

        Schema::create('academic_classes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('level', 50)->nullable();
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
        });

        Schema::create('academic_sections', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('class_id');
            $table->string('name', 100);
            $table->timestampsTz();
            $table->unique(['institution_id', 'class_id', 'name']);
            $table->unique(['id', 'institution_id', 'class_id']);
            $table->foreign(['class_id', 'institution_id'], 'academic_sections_class_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_classes')
                ->cascadeOnDelete();
        });

        Schema::create('academic_groups', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
        });

        Schema::create('academic_shifts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
        });

        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('student_number', 50);
            $table->string('full_name', 255);
            $table->string('full_name_bn', 255)->nullable();
            $table->string('gender', 20);
            $table->date('date_of_birth');
            $table->string('birth_registration_number', 50)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('address', 1000)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestampTz('admitted_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampsTz();
            $table->unique(['institution_id', 'student_number']);
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'status', 'full_name']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX students_birth_registration_unique
             ON students (institution_id, birth_registration_number)
             WHERE birth_registration_number IS NOT NULL AND birth_registration_number <> \'\'',
        );

        Schema::create('guardians', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('full_name', 255);
            $table->string('phone', 40)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('occupation', 120)->nullable();
            $table->string('address', 1000)->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
        });

        Schema::create('student_guardians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('guardian_id');
            $table->string('relationship', 50);
            $table->boolean('is_primary')->default(false);
            $table->timestampsTz();
            $table->unique(['student_id', 'guardian_id']);
            $table->foreign(['student_id', 'institution_id'], 'student_guardians_student_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->cascadeOnDelete();
            $table->foreign(['guardian_id', 'institution_id'], 'student_guardians_guardian_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('guardians')
                ->cascadeOnDelete();
        });
        DB::statement(
            'CREATE UNIQUE INDEX student_guardians_one_primary_unique
             ON student_guardians (student_id) WHERE is_primary = true',
        );

        Schema::create('student_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('section_id')->nullable();
            $table->unsignedBigInteger('group_id')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('roll_number', 40);
            $table->string('status', 20)->default('pending');
            $table->date('started_on');
            $table->date('ended_on')->nullable();
            $table->string('change_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['institution_id', 'student_id', 'status']);
            $table->foreign(['student_id', 'institution_id'], 'student_enrollments_student_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->cascadeOnDelete();
            $table->foreign(['academic_session_id', 'institution_id'], 'student_enrollments_session_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_sessions')
                ->restrictOnDelete();
            $table->foreign(['class_id', 'institution_id'], 'student_enrollments_class_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_classes')
                ->restrictOnDelete();
            $table->foreign(['section_id', 'institution_id', 'class_id'], 'student_enrollments_section_class_fk')
                ->references(['id', 'institution_id', 'class_id'])
                ->on('academic_sections')
                ->restrictOnDelete();
            $table->foreign(['group_id', 'institution_id'], 'student_enrollments_group_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_groups')
                ->restrictOnDelete();
            $table->foreign(['shift_id', 'institution_id'], 'student_enrollments_shift_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_shifts')
                ->restrictOnDelete();
        });
        DB::statement(
            'CREATE UNIQUE INDEX student_enrollments_active_session_unique
             ON student_enrollments (institution_id, academic_session_id, student_id)
             WHERE status = \'active\'',
        );
        DB::statement(
            'CREATE UNIQUE INDEX student_enrollments_roll_context_unique
             ON student_enrollments (
                 institution_id,
                 academic_session_id,
                 class_id,
                 COALESCE(section_id, 0),
                 COALESCE(group_id, 0),
                 COALESCE(shift_id, 0),
                 roll_number
             )',
        );

        Schema::create('student_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->foreign(['student_id', 'institution_id'], 'student_status_history_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->cascadeOnDelete();
        });

        Schema::create('student_documents', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->string('category', 40);
            $table->string('original_name', 255);
            $table->string('storage_path', 500);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('byte_size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->foreign(['student_id', 'institution_id'], 'student_documents_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_documents');
        Schema::dropIfExists('student_status_history');
        Schema::dropIfExists('student_enrollments');
        Schema::dropIfExists('student_guardians');
        Schema::dropIfExists('guardians');
        Schema::dropIfExists('students');
        Schema::dropIfExists('academic_shifts');
        Schema::dropIfExists('academic_groups');
        Schema::dropIfExists('academic_sections');
        Schema::dropIfExists('academic_classes');
        Schema::dropIfExists('academic_sessions');
    }
};
