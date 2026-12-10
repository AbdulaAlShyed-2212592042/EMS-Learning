<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_settings', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('locale', 2)->default('en');
            $table->string('date_format', 20)->default('d-m-Y');
            $table->string('timezone', 60)->default('Asia/Dhaka');
            $table->char('currency', 3)->default('BDT');
            $table->string('receipt_footer', 500)->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE institution_settings ADD CONSTRAINT institution_settings_values_check CHECK (locale IN ('en', 'bn') AND date_format IN ('d-m-Y', 'Y-m-d', 'm/d/Y') AND currency = 'BDT')");

        foreach (DB::table('institutions')->select('id')->get() as $institution) {
            DB::table('institution_settings')->insert([
                'public_id' => (string) \Illuminate\Support\Str::ulid(),
                'institution_id' => $institution->id,
                'locale' => 'en',
                'date_format' => 'd-m-Y',
                'timezone' => 'Asia/Dhaka',
                'currency' => 'BDT',
                'receipt_footer' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_settings');
    }
};
