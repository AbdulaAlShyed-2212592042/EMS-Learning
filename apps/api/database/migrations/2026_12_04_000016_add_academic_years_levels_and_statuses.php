<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $table): void {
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
            $table->index(['institution_id', 'status', 'starts_on']);
        });

        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('academic_year_id')->nullable()->after('institution_id');
        });

        foreach (DB::table('academic_sessions')->orderBy('id')->get() as $session) {
            $yearId = DB::table('academic_years')
                ->where('institution_id', $session->institution_id)
                ->where('name', $session->name)
                ->value('id');

            if ($yearId === null) {
                $yearId = DB::table('academic_years')->insertGetId([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $session->institution_id,
                    'name' => $session->name,
                    'starts_on' => $session->starts_on,
                    'ends_on' => $session->ends_on,
                    'status' => $session->status,
                    'created_at' => $session->created_at,
                    'updated_at' => $session->updated_at,
                ]);
            }

            DB::table('academic_sessions')
                ->where('id', $session->id)
                ->update(['academic_year_id' => $yearId]);
        }

        DB::statement('ALTER TABLE academic_sessions ALTER COLUMN academic_year_id SET NOT NULL');
        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->foreign(['academic_year_id', 'institution_id'], 'academic_sessions_year_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_years')
                ->restrictOnDelete();
            $table->index(['institution_id', 'academic_year_id', 'status']);
        });

        Schema::create('academic_class_levels', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('name', 100);
            $table->string('name_bn', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['institution_id', 'code']);
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'status', 'sort_order']);
        });

        Schema::table('academic_classes', function (Blueprint $table): void {
            $table->unsignedBigInteger('academic_level_id')->nullable()->after('institution_id');
            $table->string('status', 20)->default('active');
        });

        foreach (
            DB::table('academic_classes')
                ->select('institution_id', 'level')
                ->whereNotNull('level')
                ->whereRaw("BTRIM(level) <> ''")
                ->distinct()
                ->orderBy('institution_id')
                ->orderBy('level')
                ->get() as $classLevel
        ) {
            $levelId = DB::table('academic_class_levels')->insertGetId([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $classLevel->institution_id,
                'name' => $classLevel->level,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('academic_classes')
                ->where('institution_id', $classLevel->institution_id)
                ->where('level', $classLevel->level)
                ->update(['academic_level_id' => $levelId]);
        }

        Schema::table('academic_classes', function (Blueprint $table): void {
            $table->foreign(['academic_level_id', 'institution_id'], 'academic_classes_level_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('academic_class_levels')
                ->restrictOnDelete();
            $table->index(['institution_id', 'status', 'name']);
        });

        Schema::table('academic_sections', function (Blueprint $table): void {
            $table->string('status', 20)->default('active');
            $table->index(['institution_id', 'class_id', 'status']);
        });
        Schema::table('academic_groups', function (Blueprint $table): void {
            $table->string('status', 20)->default('active');
            $table->index(['institution_id', 'status', 'name']);
        });
        Schema::table('academic_shifts', function (Blueprint $table): void {
            $table->string('status', 20)->default('active');
            $table->index(['institution_id', 'status', 'name']);
        });
        Schema::table('academic_departments', function (Blueprint $table): void {
            $table->string('status', 20)->default('active');
            $table->index(['institution_id', 'status', 'name']);
        });
        Schema::table('academic_subjects', function (Blueprint $table): void {
            $table->string('status', 20)->default('active');
            $table->index(['institution_id', 'status', 'name']);
        });

        foreach ([
            'academic_classes',
            'academic_sections',
            'academic_groups',
            'academic_shifts',
            'academic_departments',
            'academic_subjects',
            'academic_class_levels',
        ] as $table) {
            DB::statement(
                "ALTER TABLE {$table}
                 ADD CONSTRAINT {$table}_status_check CHECK (status IN ('active', 'inactive'))",
            );
        }
        DB::statement(
            "ALTER TABLE academic_years
             ADD CONSTRAINT academic_years_status_check CHECK (status IN ('planned', 'active', 'closed', 'inactive'))",
        );
        DB::statement(
            "ALTER TABLE academic_sessions
             ADD CONSTRAINT academic_sessions_status_check CHECK (status IN ('planned', 'active', 'closed', 'inactive'))",
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE academic_sessions DROP CONSTRAINT academic_sessions_status_check');
        DB::statement('ALTER TABLE academic_years DROP CONSTRAINT academic_years_status_check');
        foreach ([
            'academic_classes',
            'academic_sections',
            'academic_groups',
            'academic_shifts',
            'academic_departments',
            'academic_subjects',
            'academic_class_levels',
        ] as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_status_check");
        }
        Schema::table('academic_subjects', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'status', 'name']);
            $table->dropColumn('status');
        });
        Schema::table('academic_departments', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'status', 'name']);
            $table->dropColumn('status');
        });
        Schema::table('academic_shifts', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'status', 'name']);
            $table->dropColumn('status');
        });
        Schema::table('academic_groups', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'status', 'name']);
            $table->dropColumn('status');
        });
        Schema::table('academic_sections', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'class_id', 'status']);
            $table->dropColumn('status');
        });
        Schema::table('academic_classes', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'status', 'name']);
            $table->dropForeign('academic_classes_level_tenant_fk');
            $table->dropColumn(['academic_level_id', 'status']);
        });
        Schema::dropIfExists('academic_class_levels');
        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->dropIndex(['institution_id', 'academic_year_id', 'status']);
            $table->dropForeign('academic_sessions_year_tenant_fk');
            $table->dropColumn('academic_year_id');
        });
        Schema::dropIfExists('academic_years');
    }
};
