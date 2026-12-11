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
            $table->string('id_card_layout', 20)->default('landscape');
        });

        DB::statement("ALTER TABLE institution_settings ADD CONSTRAINT institution_settings_id_card_layout_check CHECK (id_card_layout IN ('landscape', 'portrait'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE institution_settings DROP CONSTRAINT institution_settings_id_card_layout_check');
        Schema::table('institution_settings', function (Blueprint $table): void {
            $table->dropColumn('id_card_layout');
        });
    }
};
