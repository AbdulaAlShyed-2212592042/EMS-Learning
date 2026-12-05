<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "ALTER TABLE student_attendance_records
             ADD CONSTRAINT student_attendance_status_check
             CHECK (status IN ('present', 'absent', 'late'))",
        );
        DB::statement(
            "ALTER TABLE employee_attendance_records
             ADD CONSTRAINT employee_attendance_status_check
             CHECK (status IN ('present', 'absent', 'late'))",
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE employee_attendance_records DROP CONSTRAINT employee_attendance_status_check');
        DB::statement('ALTER TABLE student_attendance_records DROP CONSTRAINT student_attendance_status_check');
    }
};
