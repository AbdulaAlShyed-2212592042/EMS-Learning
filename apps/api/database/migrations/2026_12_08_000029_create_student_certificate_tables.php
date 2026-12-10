<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_certificate_templates', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('certificate_type', 24);
            $table->string('name', 120);
            $table->text('content');
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'status', 'certificate_type']);
        });
        DB::statement(
            "ALTER TABLE student_certificate_templates ADD CONSTRAINT student_certificate_templates_values_check
             CHECK (certificate_type IN ('transfer', 'character', 'testimonial', 'custom')
               AND status IN ('active', 'inactive') AND length(trim(name)) > 0
               AND length(trim(content)) > 0)",
        );
        DB::statement(
            'CREATE UNIQUE INDEX student_certificate_templates_name_unique
             ON student_certificate_templates (institution_id, lower(name))',
        );

        Schema::create('student_certificates', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('template_id');
            $table->string('certificate_number', 80);
            $table->string('certificate_type', 24);
            $table->date('issued_on');
            $table->jsonb('snapshot');
            $table->string('status', 20)->default('issued');
            $table->timestampTz('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestampsTz();
            $table->foreign(['student_id', 'institution_id'], 'student_certificates_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->foreign(['template_id', 'institution_id'], 'student_certificates_template_tenant_fk')
                ->references(['id', 'institution_id'])->on('student_certificate_templates')->restrictOnDelete();
            $table->index(['institution_id', 'issued_on']);
            $table->index(['institution_id', 'student_id', 'status']);
        });
        DB::statement(
            "ALTER TABLE student_certificates ADD CONSTRAINT student_certificates_values_check
             CHECK (certificate_type IN ('transfer', 'character', 'testimonial', 'custom')
               AND status IN ('issued', 'revoked')
               AND length(trim(certificate_number)) > 0
               AND ((status = 'issued' AND revoked_at IS NULL AND revocation_reason IS NULL)
                 OR (status = 'revoked' AND revoked_at IS NOT NULL AND length(trim(revocation_reason)) > 0)))",
        );
        DB::statement(
            'CREATE UNIQUE INDEX student_certificates_number_unique
             ON student_certificates (institution_id, lower(certificate_number))',
        );
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION protect_student_certificate_history() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Issued student certificates cannot be deleted';
                END IF;
                IF NEW.public_id IS DISTINCT FROM OLD.public_id
                    OR NEW.institution_id IS DISTINCT FROM OLD.institution_id
                    OR NEW.student_id IS DISTINCT FROM OLD.student_id
                    OR NEW.template_id IS DISTINCT FROM OLD.template_id
                    OR NEW.certificate_number IS DISTINCT FROM OLD.certificate_number
                    OR NEW.certificate_type IS DISTINCT FROM OLD.certificate_type
                    OR NEW.issued_on IS DISTINCT FROM OLD.issued_on
                    OR NEW.snapshot IS DISTINCT FROM OLD.snapshot
                    OR NEW.created_at IS DISTINCT FROM OLD.created_at THEN
                    RAISE EXCEPTION 'Issued student certificate snapshots are immutable';
                END IF;
                IF OLD.status = 'revoked' AND (
                    NEW.status IS DISTINCT FROM OLD.status
                    OR NEW.revoked_at IS DISTINCT FROM OLD.revoked_at
                    OR NEW.revocation_reason IS DISTINCT FROM OLD.revocation_reason
                ) THEN
                    RAISE EXCEPTION 'Certificate revocation history is immutable';
                END IF;
                IF OLD.status = 'issued' AND NEW.status NOT IN ('issued', 'revoked') THEN
                    RAISE EXCEPTION 'Invalid student certificate status transition';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER student_certificates_history_immutable
            BEFORE UPDATE OR DELETE ON student_certificates
            FOR EACH ROW EXECUTE FUNCTION protect_student_certificate_history();
            SQL);

        $this->seedCertificatePermissions();
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('slug', ['certificates.read', 'certificates.manage'])->pluck('id');
        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }
        DB::table('permissions')->whereIn('slug', ['certificates.read', 'certificates.manage'])->delete();

        DB::unprepared('DROP TRIGGER IF EXISTS student_certificates_history_immutable ON student_certificates');
        DB::unprepared('DROP FUNCTION IF EXISTS protect_student_certificate_history()');
        Schema::dropIfExists('student_certificates');
        Schema::dropIfExists('student_certificate_templates');
    }

    private function seedCertificatePermissions(): void
    {
        $now = now();
        foreach ([
            'certificates.read' => ['Student certificates: view', 'View tenant student certificate templates and issued certificates.'],
            'certificates.manage' => ['Student certificates: manage', 'Create templates, issue certificates, and record revocations.'],
        ] as $slug => [$name, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        $readId = DB::table('permissions')->where('slug', 'certificates.read')->value('id');
        $manageId = DB::table('permissions')->where('slug', 'certificates.manage')->value('id');
        foreach (DB::table('roles')->where('slug', 'institution_admin')->where('is_system', true)->pluck('id') as $roleId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $readId],
                ['created_at' => $now, 'updated_at' => $now],
            );
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $manageId],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }
};
