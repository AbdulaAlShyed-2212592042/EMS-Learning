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
        Schema::table('roles', function (Blueprint $table): void {
            $table->ulid('public_id')->nullable()->after('id');
        });

        foreach (DB::table('roles')->select('id')->orderBy('id')->get() as $role) {
            DB::table('roles')->where('id', $role->id)->update(['public_id' => (string) Str::ulid()]);
        }

        Schema::table('roles', function (Blueprint $table): void {
            $table->unique('public_id');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropColumn('public_id');
        });
    }
};
