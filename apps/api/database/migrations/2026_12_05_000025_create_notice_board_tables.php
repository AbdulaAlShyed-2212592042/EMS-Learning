<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->text('body');
            $table->string('audience', 30)->default('all');
            $table->string('priority', 20)->default('normal');
            $table->string('status', 20)->default('draft');
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'status', 'published_at', 'expires_at']);
        });
        DB::statement("ALTER TABLE notices ADD CONSTRAINT notices_audience_check CHECK (audience IN ('all', 'students', 'parents', 'teachers', 'employees', 'staff'))");
        DB::statement("ALTER TABLE notices ADD CONSTRAINT notices_priority_check CHECK (priority IN ('normal', 'important', 'emergency'))");
        DB::statement("ALTER TABLE notices ADD CONSTRAINT notices_status_check CHECK (status IN ('draft', 'published', 'archived'))");

        Schema::create('notice_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('notice_id');
            $table->unsignedBigInteger('membership_id');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
            $table->unique(['notice_id', 'membership_id']);
            $table->unique(['id', 'institution_id']);
            $table->foreign(['notice_id', 'institution_id'], 'notice_deliveries_notice_tenant_fk')
                ->references(['id', 'institution_id'])->on('notices')->cascadeOnDelete();
            $table->foreign(['membership_id', 'institution_id'], 'notice_deliveries_membership_tenant_fk')
                ->references(['id', 'institution_id'])->on('memberships')->cascadeOnDelete();
            $table->index(['institution_id', 'membership_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_deliveries');
        DB::statement("ALTER TABLE notices DROP CONSTRAINT notices_status_check");
        DB::statement("ALTER TABLE notices DROP CONSTRAINT notices_priority_check");
        DB::statement("ALTER TABLE notices DROP CONSTRAINT notices_audience_check");
        Schema::dropIfExists('notices');
    }
};
