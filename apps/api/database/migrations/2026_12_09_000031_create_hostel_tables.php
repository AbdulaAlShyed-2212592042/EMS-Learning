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
        Schema::create('hostels', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('address', 500)->nullable();
            $table->string('gender', 20);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'status']);
        });
        DB::statement("ALTER TABLE hostels ADD CONSTRAINT hostels_values_check CHECK (gender IN ('male','female','mixed') AND status IN ('active','inactive'))");

        Schema::create('hostel_rooms', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('hostel_id');
            $table->string('room_number', 40);
            $table->unsignedSmallInteger('bed_capacity');
            $table->unsignedSmallInteger('occupied_beds')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['institution_id', 'hostel_id', 'room_number']);
            $table->unique(['id', 'institution_id', 'hostel_id']);
            $table->foreign(['hostel_id', 'institution_id'], 'hostel_rooms_hostel_tenant_fk')
                ->references(['id', 'institution_id'])->on('hostels')->cascadeOnDelete();
            $table->index(['institution_id', 'hostel_id', 'status']);
        });
        DB::statement("ALTER TABLE hostel_rooms ADD CONSTRAINT hostel_rooms_values_check CHECK (bed_capacity > 0 AND occupied_beds >= 0 AND occupied_beds <= bed_capacity AND status IN ('active','inactive'))");

        Schema::create('hostel_allocations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('hostel_id');
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('student_id');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['hostel_id', 'institution_id'], 'hostel_allocations_hostel_tenant_fk')
                ->references(['id', 'institution_id'])->on('hostels')->restrictOnDelete();
            $table->foreign(['room_id', 'institution_id', 'hostel_id'], 'hostel_allocations_room_tenant_fk')
                ->references(['id', 'institution_id', 'hostel_id'])->on('hostel_rooms')->restrictOnDelete();
            $table->foreign(['student_id', 'institution_id'], 'hostel_allocations_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->index(['institution_id', 'room_id', 'status']);
        });
        DB::statement("ALTER TABLE hostel_allocations ADD CONSTRAINT hostel_allocations_values_check CHECK (status IN ('active','released','cancelled') AND (ends_on IS NULL OR ends_on >= starts_on))");
        DB::statement("CREATE UNIQUE INDEX hostel_allocations_active_student_unique ON hostel_allocations (institution_id, student_id) WHERE status = 'active'");

        Schema::create('hostel_fee_configurations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedBigInteger('amount_minor');
            $table->string('billing_period', 20);
            $table->string('currency', 3)->default('BDT');
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
        });
        DB::statement("ALTER TABLE hostel_fee_configurations ADD CONSTRAINT hostel_fee_values_check CHECK (amount_minor > 0 AND currency = 'BDT' AND billing_period IN ('monthly','termly','annual','one_time') AND status IN ('active','inactive'))");

        Schema::create('hostel_fee_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee_configuration_id');
            $table->unsignedBigInteger('student_id');
            $table->timestampTz('assigned_at')->useCurrent();
            $table->timestampsTz();
            $table->foreign(['fee_configuration_id', 'institution_id'], 'hostel_fee_assignment_fee_tenant_fk')
                ->references(['id', 'institution_id'])->on('hostel_fee_configurations')->restrictOnDelete();
            $table->foreign(['student_id', 'institution_id'], 'hostel_fee_assignment_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->unique(['institution_id', 'fee_configuration_id', 'student_id']);
        });

        $this->seedPermissions();
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('slug', ['hostel.read', 'hostel.manage'])->pluck('id');
        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }
        DB::table('roles')->where('slug', 'hostel_manager')->where('is_system', true)->delete();
        DB::table('permissions')->whereIn('slug', ['hostel.read', 'hostel.manage'])->delete();
        Schema::dropIfExists('hostel_fee_assignments');
        Schema::dropIfExists('hostel_fee_configurations');
        Schema::dropIfExists('hostel_allocations');
        Schema::dropIfExists('hostel_rooms');
        Schema::dropIfExists('hostels');
    }

    private function seedPermissions(): void
    {
        $now = now();
        foreach ([
            'hostel.read' => ['Hostel: view', 'View hostels, rooms, allocations, and fee records.'],
            'hostel.manage' => ['Hostel: manage', 'Manage hostels, rooms, allocations, and fee configuration.'],
        ] as $slug => [$name, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'created_at' => $now, 'updated_at' => $now],
            );
        }
        $read = DB::table('permissions')->where('slug', 'hostel.read')->value('id');
        $manage = DB::table('permissions')->where('slug', 'hostel.manage')->value('id');
        foreach (DB::table('institutions')->select('id')->orderBy('id')->get() as $institution) {
            $manager = DB::table('roles')->where('institution_id', $institution->id)->where('slug', 'hostel_manager')->first();
            $managerId = $manager?->id;
            if ($managerId === null) {
                $managerId = DB::table('roles')->insertGetId([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'name' => 'Hostel Manager',
                    'slug' => 'hostel_manager',
                    'is_system' => true,
                    'created_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            foreach ([
                'institution_admin' => [$read, $manage],
                'accountant' => [$read],
                'hostel_manager' => [$read, $manage],
            ] as $slug => $permissionIds) {
                $roleId = $slug === 'hostel_manager'
                    ? $managerId
                    : DB::table('roles')->where('institution_id', $institution->id)->where('slug', $slug)->value('id');
                if ($roleId === null) continue;
                foreach ($permissionIds as $permissionId) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }
};
