<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_institution_transfers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('source_institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('destination_institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->unsignedBigInteger('source_student_id');
            $table->unsignedBigInteger('destination_student_id')->nullable();
            $table->string('status', 32);
            $table->jsonb('snapshot');
            $table->string('consentor_name', 255);
            $table->date('consented_at');
            $table->string('request_reason', 500);
            $table->foreignId('consent_attested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('source_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('source_approved_at')->nullable();
            $table->foreignId('destination_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('destination_decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'source_institution_id', 'destination_institution_id']);
            $table->foreign(['source_student_id', 'source_institution_id'], 'student_transfers_source_student_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->restrictOnDelete();
            $table->foreign(['destination_student_id', 'destination_institution_id'], 'student_transfers_destination_student_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('students')
                ->restrictOnDelete();
            $table->index(['source_institution_id', 'status', 'created_at']);
            $table->index(['destination_institution_id', 'status', 'created_at']);
        });

        DB::statement(
            "ALTER TABLE student_institution_transfers
             ADD CONSTRAINT student_institution_transfers_state_check
             CHECK (
                 source_institution_id <> destination_institution_id
                 AND status IN ('awaiting_source_approval', 'awaiting_destination_approval', 'accepted', 'rejected')
                 AND (
                     (status = 'accepted' AND destination_student_id IS NOT NULL
                         AND source_approved_at IS NOT NULL AND destination_decided_at IS NOT NULL)
                     OR (status <> 'accepted' AND destination_student_id IS NULL)
                 )
                 AND (
                     (status IN ('awaiting_destination_approval', 'accepted', 'rejected')
                         AND source_approved_by IS NOT NULL AND source_approved_at IS NOT NULL)
                     OR (status = 'awaiting_source_approval'
                         AND source_approved_by IS NULL AND source_approved_at IS NULL)
                 )
                 AND (
                     (status IN ('accepted', 'rejected')
                         AND destination_decided_by IS NOT NULL AND destination_decided_at IS NOT NULL
                         AND decision_reason IS NOT NULL)
                     OR (status IN ('awaiting_source_approval', 'awaiting_destination_approval')
                         AND destination_decided_by IS NULL AND destination_decided_at IS NULL)
                 )
             )",
        );
        DB::statement(
            "CREATE UNIQUE INDEX student_transfers_one_pending_per_student
             ON student_institution_transfers (source_student_id)
             WHERE status IN ('awaiting_source_approval', 'awaiting_destination_approval')",
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS student_transfers_one_pending_per_student');
        Schema::dropIfExists('student_institution_transfers');
    }
};
