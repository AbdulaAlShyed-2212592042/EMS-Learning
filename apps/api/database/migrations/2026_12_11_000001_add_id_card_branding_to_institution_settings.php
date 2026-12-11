<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institution_settings', function (Blueprint $table): void {
            $table->string('id_card_theme', 20)->default('emerald');
            $table->string('id_card_footer', 200)->nullable();
        });

        DB::statement("ALTER TABLE institution_settings ADD CONSTRAINT institution_settings_id_card_theme_check CHECK (id_card_theme IN ('emerald', 'blue', 'maroon'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE institution_settings DROP CONSTRAINT institution_settings_id_card_theme_check');
        Schema::table('institution_settings', function (Blueprint $table): void {
            $table->dropColumn(['id_card_theme', 'id_card_footer']);
        });
    }
};
