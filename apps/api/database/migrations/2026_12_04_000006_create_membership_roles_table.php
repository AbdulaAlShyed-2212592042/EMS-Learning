<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_roles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('membership_id');
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('role_id');
            $table->timestampsTz();
            $table->unique(['membership_id', 'role_id']);
            $table->foreign(['membership_id', 'institution_id'], 'membership_roles_membership_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('memberships')
                ->cascadeOnDelete();
            $table->foreign(['role_id', 'institution_id'], 'membership_roles_role_tenant_fk')
                ->references(['id', 'institution_id'])
                ->on('roles')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_roles');
    }
};
