<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->unique(['id', 'academic_year_id', 'institution_id'], 'academic_sessions_year_tenant_unique');
        });

        Schema::table('fee_assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('academic_year_id')->nullable();
            $table->foreign(['academic_year_id', 'institution_id'], 'fee_assignments_year_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_years')
                ->restrictOnDelete();
            $table->index(['institution_id', 'academic_year_id', 'status']);
        });

        DB::statement('DROP INDEX fee_assignments_active_target_unique');
        DB::statement(
            "CREATE UNIQUE INDEX fee_assignments_active_target_unique
             ON fee_assignments (
                 institution_id,
                 fee_category_id,
                 COALESCE(academic_year_id, 0),
                 COALESCE(student_id, 0),
                 COALESCE(class_id, 0),
                 starts_on
             ) WHERE status = 'active'",
        );

        Schema::table('fee_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('academic_year_id')->nullable();
            $table->unsignedBigInteger('class_id')->nullable();
            $table->unsignedBigInteger('section_id')->nullable();
        });

        DB::statement(
            'UPDATE fee_invoices AS i
             SET academic_year_id = s.academic_year_id
             FROM academic_sessions AS s
             WHERE s.id = i.academic_session_id
               AND s.institution_id = i.institution_id',
        );
        DB::statement(
            'UPDATE fee_invoices AS i
             SET class_id = (
                 SELECT e.class_id
                 FROM student_enrollments AS e
                 WHERE e.institution_id = i.institution_id
                   AND e.student_id = i.student_id
                   AND e.academic_session_id = i.academic_session_id
                   AND e.started_on <= i.issued_at::date
                   AND (e.ended_on IS NULL OR e.ended_on >= i.issued_at::date)
                 ORDER BY e.started_on DESC, e.id DESC
                 LIMIT 1
             )',
        );
        DB::statement(
            'UPDATE fee_invoices AS i
             SET section_id = (
                 SELECT e.section_id
                 FROM student_enrollments AS e
                 WHERE e.institution_id = i.institution_id
                   AND e.student_id = i.student_id
                   AND e.academic_session_id = i.academic_session_id
                   AND e.started_on <= i.issued_at::date
                   AND (e.ended_on IS NULL OR e.ended_on >= i.issued_at::date)
                 ORDER BY e.started_on DESC, e.id DESC
                 LIMIT 1
             )',
        );
        DB::statement('ALTER TABLE fee_invoices ALTER COLUMN academic_year_id SET NOT NULL');

        Schema::table('fee_invoices', function (Blueprint $table): void {
            $table->foreign(['academic_year_id', 'institution_id'], 'fee_invoices_year_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_years')
                ->restrictOnDelete();
            $table->foreign(
                ['academic_session_id', 'academic_year_id', 'institution_id'],
                'fee_invoices_session_year_tenant_fk',
            )->references(['id', 'academic_year_id', 'institution_id'])
                ->on('academic_sessions')
                ->restrictOnDelete();
            $table->foreign(['class_id', 'institution_id'], 'fee_invoices_class_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_classes')
                ->restrictOnDelete();
            $table->foreign(['section_id', 'institution_id', 'class_id'], 'fee_invoices_section_class_fk')
                ->references(['id', 'institution_id', 'class_id'])
                ->on('academic_sections')
                ->restrictOnDelete();
            $table->index(['institution_id', 'academic_year_id', 'class_id', 'issued_at']);
        });

        Schema::table('fee_invoice_adjustments', function (Blueprint $table): void {
            $table->string('status', 20)->default('approved');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->index(['institution_id', 'status', 'created_at']);
        });
        DB::table('fee_invoice_adjustments')
            ->where('status', 'approved')
            ->update([
                'decided_by' => DB::raw('created_by'),
                'decided_at' => DB::raw('created_at'),
            ]);
        DB::statement(
            "ALTER TABLE fee_invoice_adjustments
             ADD CONSTRAINT fee_invoice_adjustments_decision_check
             CHECK (
                 status IN ('pending', 'approved', 'rejected')
                 AND (
                     (status = 'pending' AND decided_by IS NULL AND decided_at IS NULL)
                     OR (status IN ('approved', 'rejected') AND decided_by IS NOT NULL AND decided_at IS NOT NULL)
                 )
             )",
        );
    }

    public function down(): void
    {
        if (DB::table('fee_invoices')->exists()) {
            throw new \LogicException('Migration 20 cannot be rolled back while finance invoices use its academic snapshots.');
        }
        if (DB::table('fee_invoice_adjustments')
            ->where(function ($query): void {
                $query->where('status', '<>', 'approved')
                    ->orWhereColumn('decided_by', '<>', 'created_by');
            })
            ->exists()) {
            throw new \LogicException('Migration 20 cannot be rolled back while independent adjustment decisions exist.');
        }

        DB::statement('ALTER TABLE fee_invoice_adjustments DROP CONSTRAINT fee_invoice_adjustments_decision_check');
        Schema::table('fee_invoice_adjustments', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'status', 'created_at']);
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['status', 'decided_at', 'decision_reason']);
        });

        Schema::table('fee_invoices', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'academic_year_id', 'class_id', 'issued_at']);
            $table->dropForeign('fee_invoices_section_class_fk');
            $table->dropForeign('fee_invoices_class_tenant_fk');
            $table->dropForeign('fee_invoices_session_year_tenant_fk');
            $table->dropForeign('fee_invoices_year_tenant_fk');
            $table->dropColumn(['section_id', 'class_id', 'academic_year_id']);
        });
        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->dropUnique('academic_sessions_year_tenant_unique');
        });

        DB::statement('DROP INDEX fee_assignments_active_target_unique');
        Schema::table('fee_assignments', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'academic_year_id', 'status']);
            $table->dropForeign('fee_assignments_year_tenant_fk');
            $table->dropColumn('academic_year_id');
        });
        DB::statement(
            "CREATE UNIQUE INDEX fee_assignments_active_target_unique
             ON fee_assignments (
                 institution_id,
                 fee_category_id,
                 COALESCE(student_id, 0),
                 COALESCE(class_id, 0),
                 starts_on
             ) WHERE status = 'active'",
        );
    }
};
