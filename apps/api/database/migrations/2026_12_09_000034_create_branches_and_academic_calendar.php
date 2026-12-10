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
        Schema::create('institution_branches', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 40)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 180)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['institution_id', 'code']);
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'status']);
        });
        DB::statement("ALTER TABLE institution_branches ADD CONSTRAINT institution_branches_status_check CHECK (status IN ('active', 'inactive'))");
        DB::statement("CREATE UNIQUE INDEX institution_branches_name_case_insensitive_unique ON institution_branches (institution_id, lower(name))");

        Schema::create('academic_calendar_holidays', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('academic_year_id')->nullable();
            $table->string('title', 180);
            $table->string('title_bn', 180)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('category', 30)->default('holiday');
            $table->string('status', 20)->default('published');
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['academic_year_id', 'institution_id'], 'academic_holidays_year_tenant_fk')
                ->references(['id', 'institution_id'])->on('academic_years')->restrictOnDelete();
            $table->index(['institution_id', 'academic_year_id', 'starts_on', 'status']);
        });
        DB::statement("ALTER TABLE academic_calendar_holidays ADD CONSTRAINT academic_calendar_holidays_dates_check CHECK (ends_on >= starts_on)");
        DB::statement("ALTER TABLE academic_calendar_holidays ADD CONSTRAINT academic_calendar_holidays_values_check CHECK (category IN ('holiday', 'event', 'exam', 'break', 'other') AND status IN ('draft', 'published', 'cancelled'))");
        DB::statement("CREATE UNIQUE INDEX academic_calendar_holidays_period_unique ON academic_calendar_holidays (institution_id, coalesce(academic_year_id, 0), starts_on, ends_on, lower(title))");
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_calendar_holidays');
        Schema::dropIfExists('institution_branches');
    }
};
