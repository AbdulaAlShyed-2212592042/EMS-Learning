<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table): void {
            $table->string('logo_path', 500)->nullable();
            $table->string('logo_original_name', 255)->nullable();
            $table->string('logo_mime_type', 100)->nullable();
            $table->unsignedInteger('logo_byte_size')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table): void {
            $table->dropColumn([
                'logo_path',
                'logo_original_name',
                'logo_mime_type',
                'logo_byte_size',
            ]);
        });
    }
};
