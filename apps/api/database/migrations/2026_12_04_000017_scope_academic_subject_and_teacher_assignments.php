<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_class_subjects', function (Blueprint $table): void {
            $table->unsignedBigInteger('section_id')->nullable()->after('class_id');
            $table->foreign(['section_id', 'institution_id', 'class_id'], 'academic_class_subjects_section_class_fk')
                ->references(['id', 'institution_id', 'class_id'])
                ->on('academic_sections')
                ->restrictOnDelete();
            $table->index(['institution_id', 'academic_session_id', 'section_id', 'ends_on']);
        });
        DB::statement('DROP INDEX academic_class_subjects_active_unique');
        DB::statement(
            'CREATE UNIQUE INDEX academic_class_subjects_active_unique
             ON academic_class_subjects (
                 institution_id,
                 academic_session_id,
                 class_id,
                 COALESCE(section_id, 0),
                 subject_id
             )
             WHERE ends_on IS NULL',
        );

        Schema::table('employee_teaching_assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('subject_id')->nullable()->after('subject_name');
            $table->foreign(['subject_id', 'institution_id'], 'employee_assignments_subject_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_subjects')
                ->restrictOnDelete();
        });
        DB::statement(
            'CREATE UNIQUE INDEX employee_teaching_assignments_subject_active_unique
             ON employee_teaching_assignments (
                 institution_id,
                 employee_id,
                 academic_session_id,
                 class_id,
                 COALESCE(section_id, 0),
                 subject_id
             )
             WHERE subject_id IS NOT NULL AND ends_on IS NULL',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS employee_teaching_assignments_subject_active_unique');
        Schema::table('employee_teaching_assignments', function (Blueprint $table): void {
            $table->dropForeign('employee_assignments_subject_tenant_fk');
            $table->dropColumn('subject_id');
        });
        DB::statement('DROP INDEX academic_class_subjects_active_unique');
        Schema::table('academic_class_subjects', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'academic_session_id', 'section_id', 'ends_on']);
            $table->dropForeign('academic_class_subjects_section_class_fk');
            $table->dropColumn('section_id');
        });
        DB::statement(
            'CREATE UNIQUE INDEX academic_class_subjects_active_unique
             ON academic_class_subjects (institution_id, academic_session_id, class_id, subject_id)
             WHERE ends_on IS NULL',
        );
    }
};
