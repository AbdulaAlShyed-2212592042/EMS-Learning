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
        Schema::create('inventory_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('contact_name', 180)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'status']);
        });
        DB::statement(
            "ALTER TABLE inventory_suppliers ADD CONSTRAINT inventory_suppliers_status_check
             CHECK (status IN ('active', 'inactive'))",
        );
        DB::statement(
            'CREATE UNIQUE INDEX inventory_suppliers_name_unique
             ON inventory_suppliers (institution_id, lower(name))',
        );

        Schema::create('inventory_categories', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->index(['institution_id', 'name']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX inventory_categories_name_unique
             ON inventory_categories (institution_id, lower(name))',
        );

        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('preferred_supplier_id')->nullable();
            $table->string('name', 180);
            $table->string('sku', 80)->nullable();
            $table->string('item_type', 30);
            $table->string('unit', 30)->default('piece');
            $table->unsignedInteger('quantity_on_hand')->default(0);
            $table->unsignedInteger('reorder_level')->default(0);
            $table->unsignedBigInteger('unit_cost_minor')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['category_id', 'institution_id'], 'inventory_items_category_tenant_fk')
                ->references(['id', 'institution_id'])->on('inventory_categories')->restrictOnDelete();
            $table->foreign(['preferred_supplier_id', 'institution_id'], 'inventory_items_supplier_tenant_fk')
                ->references(['id', 'institution_id'])->on('inventory_suppliers')->restrictOnDelete();
            $table->index(['institution_id', 'status', 'name']);
            $table->index(['institution_id', 'category_id']);
        });
        DB::statement(
            "ALTER TABLE inventory_items ADD CONSTRAINT inventory_items_values_check
             CHECK (item_type IN ('asset', 'furniture', 'stationery', 'other')
                AND status IN ('active', 'inactive')
                AND quantity_on_hand >= 0 AND reorder_level >= 0 AND unit_cost_minor >= 0)",
        );
        DB::statement(
            'CREATE UNIQUE INDEX inventory_items_sku_unique
             ON inventory_items (institution_id, lower(sku)) WHERE sku IS NOT NULL',
        );

        Schema::create('inventory_purchases', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('purchased_on');
            $table->string('reference', 120)->nullable();
            $table->text('note')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['supplier_id', 'institution_id'], 'inventory_purchases_supplier_tenant_fk')
                ->references(['id', 'institution_id'])->on('inventory_suppliers')->restrictOnDelete();
            $table->index(['institution_id', 'purchased_on']);
        });

        Schema::create('inventory_purchase_lines', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('item_id');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_cost_minor');
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['purchase_id', 'institution_id'], 'inventory_purchase_lines_purchase_tenant_fk')
                ->references(['id', 'institution_id'])->on('inventory_purchases')->cascadeOnDelete();
            $table->foreign(['item_id', 'institution_id'], 'inventory_purchase_lines_item_tenant_fk')
                ->references(['id', 'institution_id'])->on('inventory_items')->restrictOnDelete();
            $table->index(['institution_id', 'purchase_id']);
        });
        DB::statement(
            'ALTER TABLE inventory_purchase_lines ADD CONSTRAINT inventory_purchase_lines_values_check
             CHECK (quantity > 0 AND unit_cost_minor >= 0)',
        );

        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('item_id');
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->unsignedBigInteger('purchase_line_id')->nullable();
            $table->unsignedBigInteger('reversal_of_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('movement_type', 20);
            $table->integer('quantity_delta');
            $table->unsignedBigInteger('unit_cost_minor')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->timestampsTz();
            $table->unique(['id', 'institution_id']);
            $table->foreign(['item_id', 'institution_id'], 'inventory_movements_item_tenant_fk')
                ->references(['id', 'institution_id'])->on('inventory_items')->restrictOnDelete();
            $table->foreign(['purchase_id', 'institution_id'], 'inventory_movements_purchase_tenant_fk')
                ->references(['id', 'institution_id'])->on('inventory_purchases')->restrictOnDelete();
            $table->foreign(['purchase_line_id', 'institution_id'], 'inventory_movements_line_tenant_fk')
                ->references(['id', 'institution_id'])->on('inventory_purchase_lines')->restrictOnDelete();
            $table->foreign(['reversal_of_id', 'institution_id'], 'inventory_movements_reversal_tenant_fk')
                ->references(['id', 'institution_id'])->on('inventory_movements')->restrictOnDelete();
            $table->index(['institution_id', 'item_id', 'occurred_at']);
        });
        DB::statement(
            "ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_values_check
             CHECK (quantity_delta <> 0 AND movement_type IN ('purchase', 'issue', 'adjustment', 'reversal')
                AND (unit_cost_minor IS NULL OR unit_cost_minor >= 0)
                AND (movement_type <> 'purchase' OR (quantity_delta > 0 AND purchase_id IS NOT NULL AND purchase_line_id IS NOT NULL))
                AND (movement_type <> 'issue' OR quantity_delta < 0)
                AND (movement_type <> 'adjustment' OR purchase_id IS NULL)
                AND (movement_type <> 'reversal' OR reversal_of_id IS NOT NULL))",
        );
        DB::statement(
            'CREATE UNIQUE INDEX inventory_movements_reversal_once_unique
             ON inventory_movements (institution_id, reversal_of_id) WHERE reversal_of_id IS NOT NULL',
        );
        DB::unprepared(
            'CREATE FUNCTION prevent_inventory_movement_mutation() RETURNS trigger AS $$
             BEGIN
                 RAISE EXCEPTION \'Inventory movement history is immutable\';
             END;
             $$ LANGUAGE plpgsql',
        );
        DB::unprepared(
            'CREATE TRIGGER inventory_movements_immutable
             BEFORE UPDATE OR DELETE ON inventory_movements
             FOR EACH ROW EXECUTE FUNCTION prevent_inventory_movement_mutation()',
        );

        $this->seedInventoryPermissions();
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inventory_movements_immutable ON inventory_movements');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_inventory_movement_mutation()');
        $permissionIds = DB::table('permissions')->whereIn('slug', ['inventory.read', 'inventory.manage'])->pluck('id');
        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }
        DB::table('roles')->where('slug', 'inventory_manager')->where('is_system', true)->delete();
        DB::table('permissions')->whereIn('slug', ['inventory.read', 'inventory.manage'])->delete();

        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_purchase_lines');
        Schema::dropIfExists('inventory_purchases');
        Schema::dropIfExists('inventory_items');
        Schema::dropIfExists('inventory_categories');
        Schema::dropIfExists('inventory_suppliers');
    }

    private function seedInventoryPermissions(): void
    {
        $now = now();
        foreach ([
            'inventory.read' => ['Inventory: view', 'View tenant inventory, suppliers, purchases and stock movements.'],
            'inventory.manage' => ['Inventory: manage', 'Manage tenant inventory and record auditable stock movements.'],
        ] as $slug => [$name, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        $read = DB::table('permissions')->where('slug', 'inventory.read')->value('id');
        $manage = DB::table('permissions')->where('slug', 'inventory.manage')->value('id');
        foreach (DB::table('institutions')->select('id')->orderBy('id')->get() as $institution) {
            $manager = DB::table('roles')->where('institution_id', $institution->id)
                ->where('slug', 'inventory_manager')->first();
            $managerId = $manager?->is_system ? $manager->id : null;
            if ($manager === null) {
                $managerId = DB::table('roles')->insertGetId([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'name' => 'Inventory Manager',
                    'slug' => 'inventory_manager',
                    'is_system' => true,
                    'created_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $roles = [
                'institution_admin' => [$read, $manage],
                'accountant' => [$read],
                'inventory_manager' => [$read, $manage],
            ];
            foreach ($roles as $slug => $permissionIds) {
                $roleId = $slug === 'inventory_manager'
                    ? $managerId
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
