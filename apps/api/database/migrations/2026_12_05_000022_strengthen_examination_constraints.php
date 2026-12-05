<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE UNIQUE INDEX examination_subjects_section_unique
             ON examination_subjects (examination_id, academic_class_id, academic_section_id, subject_id)
             WHERE academic_section_id IS NOT NULL',
        );
        DB::statement(
            'CREATE UNIQUE INDEX examination_subjects_class_unique
             ON examination_subjects (examination_id, academic_class_id, subject_id)
             WHERE academic_section_id IS NULL',
        );
        DB::statement(
            'CREATE UNIQUE INDEX grading_systems_default_unique
             ON grading_systems (institution_id)
             WHERE is_default = true',
        );
        DB::statement(
            'CREATE UNIQUE INDEX examination_schedule_conflict_unique
             ON examination_schedules (institution_id, examination_id, academic_class_id, academic_section_id, exam_date, starts_at, ends_at)
             WHERE status = \'scheduled\'',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX examination_schedule_conflict_unique');
        DB::statement('DROP INDEX grading_systems_default_unique');
        DB::statement('DROP INDEX examination_subjects_class_unique');
        DB::statement('DROP INDEX examination_subjects_section_unique');
    }
};
