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
        Schema::create('transport_vehicles', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('registration_number', 80);
            $table->string('description', 160)->nullable();
            $table->unsignedSmallInteger('capacity');
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['institution_id', 'registration_number']);
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'status']);
        });
        DB::statement(
            "ALTER TABLE transport_vehicles ADD CONSTRAINT transport_vehicles_capacity_check
             CHECK (capacity > 0 AND status IN ('active', 'inactive'))",
        );

        Schema::create('transport_drivers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('full_name', 180);
            $table->string('phone', 40)->nullable();
            $table->string('license_number', 100);
            $table->date('license_expires_on');
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['institution_id', 'license_number']);
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'status', 'license_expires_on']);
        });
        DB::statement(
            "ALTER TABLE transport_drivers ADD CONSTRAINT transport_drivers_status_check
             CHECK (status IN ('active', 'inactive'))",
        );

        Schema::create('transport_routes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedBigInteger('vehicle_id');
            $table->unsignedBigInteger('driver_id');
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['institution_id', 'name']);
            $table->unique(['id', 'institution_id']);
            $table->foreign(['vehicle_id', 'institution_id'], 'transport_routes_vehicle_tenant_fk')
                ->references(['id', 'institution_id'])->on('transport_vehicles')->restrictOnDelete();
            $table->foreign(['driver_id', 'institution_id'], 'transport_routes_driver_tenant_fk')
                ->references(['id', 'institution_id'])->on('transport_drivers')->restrictOnDelete();
            $table->index(['institution_id', 'status']);
        });
        DB::statement(
            "ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_status_check
             CHECK (status IN ('active', 'inactive'))",
        );
        DB::statement(
            "CREATE UNIQUE INDEX transport_routes_active_vehicle_unique
             ON transport_routes (institution_id, vehicle_id) WHERE status = 'active'",
        );
        DB::statement(
            "CREATE UNIQUE INDEX transport_routes_active_driver_unique
             ON transport_routes (institution_id, driver_id) WHERE status = 'active'",
        );
        DB::statement(
            'CREATE UNIQUE INDEX transport_routes_name_case_insensitive_unique
             ON transport_routes (institution_id, lower(name))',
        );

        Schema::create('transport_route_stops', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('route_id');
            $table->unsignedSmallInteger('stop_order');
            $table->string('name', 120);
            $table->string('address', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id', 'route_id']);
            $table->foreign(['route_id', 'institution_id'], 'transport_route_stops_route_tenant_fk')
                ->references(['id', 'institution_id'])->on('transport_routes')->cascadeOnDelete();
        });
        DB::statement(
            'ALTER TABLE transport_route_stops ADD CONSTRAINT transport_route_stops_order_check
             CHECK (stop_order > 0)',
        );
        DB::statement(
            'CREATE UNIQUE INDEX transport_route_stops_order_unique
             ON transport_route_stops (institution_id, route_id, stop_order)',
        );
        DB::statement(
            'CREATE UNIQUE INDEX transport_route_stops_name_unique
             ON transport_route_stops (institution_id, route_id, lower(name))',
        );

        Schema::create('transport_student_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('route_id');
            $table->unsignedBigInteger('stop_id');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['student_id', 'institution_id'], 'transport_assignments_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->foreign(['route_id', 'institution_id'], 'transport_assignments_route_tenant_fk')
                ->references(['id', 'institution_id'])->on('transport_routes')->restrictOnDelete();
            $table->foreign(['stop_id', 'institution_id', 'route_id'], 'transport_assignments_stop_route_tenant_fk')
                ->references(['id', 'institution_id', 'route_id'])->on('transport_route_stops')->restrictOnDelete();
            $table->index(['institution_id', 'route_id', 'status']);
        });
        DB::statement(
            "ALTER TABLE transport_student_assignments ADD CONSTRAINT transport_assignments_status_dates_check
             CHECK (status IN ('active', 'inactive') AND (ends_on IS NULL OR ends_on >= starts_on))",
        );
        DB::statement(
            "CREATE UNIQUE INDEX transport_student_assignments_active_student_unique
             ON transport_student_assignments (institution_id, student_id) WHERE status = 'active'",
        );

        Schema::create('transport_fee_configurations', function (Blueprint $table): void {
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
            $table->index(['institution_id', 'status']);
        });
        DB::statement(
            "ALTER TABLE transport_fee_configurations ADD CONSTRAINT transport_fee_configuration_values_check
             CHECK (amount_minor > 0 AND currency = 'BDT'
                AND billing_period IN ('monthly', 'termly', 'annual', 'one_time')
                AND status IN ('active', 'inactive'))",
        );

        Schema::create('transport_fee_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee_configuration_id');
            $table->unsignedBigInteger('student_id');
            $table->timestampTz('assigned_at')->useCurrent();
            $table->timestampsTz();
            $table->foreign(['fee_configuration_id', 'institution_id'], 'transport_fee_assignments_fee_tenant_fk')
                ->references(['id', 'institution_id'])->on('transport_fee_configurations')->restrictOnDelete();
            $table->foreign(['student_id', 'institution_id'], 'transport_fee_assignments_student_tenant_fk')
                ->references(['id', 'institution_id'])->on('students')->restrictOnDelete();
            $table->unique(['institution_id', 'fee_configuration_id', 'student_id'], 'transport_fee_assignment_once_unique');
            $table->index(['institution_id', 'student_id']);
        });

        $this->seedTransportPermissions();
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('slug', ['transport.read', 'transport.manage'])->pluck('id');
        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }
        DB::table('roles')->where('slug', 'transport_coordinator')->where('is_system', true)->delete();
        DB::table('permissions')->whereIn('slug', ['transport.read', 'transport.manage'])->delete();

        Schema::dropIfExists('transport_fee_assignments');
        Schema::dropIfExists('transport_fee_configurations');
        Schema::dropIfExists('transport_student_assignments');
        Schema::dropIfExists('transport_route_stops');
        Schema::dropIfExists('transport_routes');
        Schema::dropIfExists('transport_drivers');
        Schema::dropIfExists('transport_vehicles');
    }

    private function seedTransportPermissions(): void
    {
        $now = now();
        foreach ([
            'transport.read' => ['Transport: view', 'View vehicles, drivers, routes, student assignments, and fee records.'],
            'transport.manage' => ['Transport: manage', 'Manage tenant transport setup, assignments, and fee configuration.'],
        ] as $slug => [$name, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        $readPermissionId = DB::table('permissions')->where('slug', 'transport.read')->value('id');
        $managePermissionId = DB::table('permissions')->where('slug', 'transport.manage')->value('id');
        $rolePermissions = [
            'institution_admin' => [$readPermissionId, $managePermissionId],
            'accountant' => [$readPermissionId],
        ];

        foreach (DB::table('institutions')->select('id')->orderBy('id')->get() as $institution) {
            $coordinator = DB::table('roles')->where('institution_id', $institution->id)
                ->where('slug', 'transport_coordinator')->first();
            $coordinatorId = $coordinator?->is_system ? $coordinator->id : null;
            if ($coordinator === null) {
                $coordinatorId = DB::table('roles')->insertGetId([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'name' => 'Transport Coordinator',
                    'slug' => 'transport_coordinator',
                    'is_system' => true,
                    'created_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $rolePermissions['transport_coordinator'] = [$readPermissionId, $managePermissionId];

            foreach ($rolePermissions as $slug => $permissionIds) {
                $roleId = $slug === 'transport_coordinator'
                    ? $coordinatorId
                    : DB::table('roles')->where('institution_id', $institution->id)->where('slug', $slug)->value('id');
                if ($roleId === null) {
                    continue;
                }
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
