<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->unique(
                ['id', 'institution_id', 'student_id'],
                'student_enrollments_attendance_tenant_unique',
            );
        });

        Schema::create('student_attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('enrollment_id');
            $table->date('attendance_date');
            $table->string('status', 20);
            $table->string('remarks', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(
                ['institution_id', 'enrollment_id', 'attendance_date'],
                'student_attendance_enrollment_date_unique',
            );
            $table->foreign(['student_id', 'institution_id'], 'student_attendance_student_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->cascadeOnDelete();
            $table->foreign(
                ['enrollment_id', 'institution_id', 'student_id'],
                'student_attendance_enrollment_student_tenant_fk',
            )
                ->references(['id', 'institution_id', 'student_id'])
                ->on('student_enrollments')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'attendance_date', 'status']);
        });

        Schema::create('employee_attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->date('attendance_date');
            $table->string('status', 20);
            $table->string('remarks', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(
                ['institution_id', 'employee_id', 'attendance_date'],
                'employee_attendance_employee_date_unique',
            );
            $table->foreign(['employee_id', 'institution_id'], 'employee_attendance_employee_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('employees')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'attendance_date', 'status']);
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('employee_attendance_records');
        Schema::dropIfExists('student_attendance_records');
        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->dropUnique('student_enrollments_attendance_tenant_unique');
        });
    }
};
