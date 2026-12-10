<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestampsTz();
        });

        $now = now();
        DB::table('platform_settings')->insert([
            [
                'key' => 'platform_name',
                'value' => 'Education Management System',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'support_email',
                'value' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'default_trial_days',
                'value' => '14',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'default_grace_days',
                'value' => '7',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $now = now();
        $permissionId = DB::table('permissions')->insertGetId([
            'slug' => 'platform.settings.manage',
            'name' => 'Platform settings: manage',
            'description' => 'Manage global EMS platform settings.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        foreach (DB::table('roles')->whereNull('institution_id')->where('slug', 'super_admin')->get() as $role) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->id,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $permission = DB::table('permissions')->where('slug', 'platform.settings.manage')->first();
        if ($permission) {
            DB::table('role_permissions')->where('permission_id', $permission->id)->delete();
            DB::table('permissions')->where('id', $permission->id)->delete();
        }
        Schema::dropIfExists('platform_settings');
    }
};
