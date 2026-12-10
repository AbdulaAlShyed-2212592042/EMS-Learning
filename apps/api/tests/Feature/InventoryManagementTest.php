<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class InventoryManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Institution $institution;
    private Institution $otherInstitution;
    private User $admin;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        $this->createFixtures();
    }

    public function test_purchase_receipt_issue_adjustment_and_reversal_keep_stock_balanced_and_ledger_separate(): void
    {
        $this->assertDatabaseCount('inventory_suppliers', 0);
        $this->assertDatabaseCount('inventory_purchases', 0);
        $this->assertDatabaseCount('finance_ledger_transactions', 0);
        $supplier = $this->tenantRequest()->postJson('/api/v1/inventory/suppliers', [
            'name' => 'Stationery House',
            'phone' => '+8801700000000',
        ])->assertCreated()->json('data');
        $category = $this->tenantRequest()->postJson('/api/v1/inventory/categories', [
            'name' => 'Classroom supplies',
        ])->assertCreated()->json('data');
        $item = $this->tenantRequest()->postJson('/api/v1/inventory/items', [
            'name' => 'Exercise book',
            'sku' => 'BOOK-01',
            'category_public_id' => $category['public_id'],
            'preferred_supplier_public_id' => $supplier['public_id'],
            'item_type' => 'stationery',
            'reorder_level' => 3,
        ])->assertCreated()->json('data');

        $purchase = $this->tenantRequest()->postJson('/api/v1/inventory/purchases', [
            'supplier_public_id' => $supplier['public_id'],
            'purchased_on' => today()->toDateString(),
            'reference' => 'INV-100',
            'lines' => [[
                'item_public_id' => $item['public_id'],
                'quantity' => 10,
                'unit_cost_minor' => 2500,
            ]],
        ])->assertCreated()->json('data');
        $this->assertSame(10, $this->itemQuantity($item['public_id']));
        $this->assertSame(1, count($purchase['lines']));
        $this->assertDatabaseCount('finance_ledger_transactions', 0);

        $issue = $this->tenantRequest()->postJson('/api/v1/inventory/issue', [
            'item_public_id' => $item['public_id'],
            'quantity_delta' => 4,
            'reason' => 'Class distribution',
        ])->assertCreated()->json('data');
        $this->assertSame(-4, $issue['quantity_delta']);
        $this->assertSame(6, $this->itemQuantity($item['public_id']));

        $this->tenantRequest()->postJson('/api/v1/inventory/issue', [
            'item_public_id' => $item['public_id'],
            'quantity_delta' => 7,
            'reason' => 'Over-issue',
        ])->assertConflict();
        $this->assertSame(6, $this->itemQuantity($item['public_id']));

        $this->tenantRequest()->postJson('/api/v1/inventory/adjustments', [
            'item_public_id' => $item['public_id'],
            'quantity_delta' => -2,
            'reason' => 'Physical count',
        ])->assertCreated();
        $this->assertSame(4, $this->itemQuantity($item['public_id']));

        $this->tenantRequest()->postJson('/api/v1/inventory/movements/'.$issue['public_id'].'/reverse', [
            'reason' => 'Issue entered in error',
        ])->assertCreated()->assertJsonPath('data.quantity_delta', 4);
        $this->assertSame(8, $this->itemQuantity($item['public_id']));
        $this->tenantRequest()->postJson('/api/v1/inventory/movements/'.$issue['public_id'].'/reverse', [
            'reason' => 'Duplicate reversal',
        ])->assertConflict();
        $this->assertDatabaseHas('audit_events', ['action' => 'inventory.stock.reversed']);
        $this->assertDatabaseHas('audit_events', ['action' => 'inventory.purchase.created']);
        $this->assertDatabaseCount('finance_ledger_transactions', 0);
    }

    public function test_inventory_resources_and_related_foreign_keys_are_tenant_scoped(): void
    {
        $foreignCategory = DB::table('inventory_categories')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Other tenant category',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $foreignCategoryPublicId = DB::table('inventory_categories')->where('id', $foreignCategory)->value('public_id');
        $this->tenantRequest()->postJson('/api/v1/inventory/items', [
            'name' => 'Cross-tenant item',
            'category_public_id' => $foreignCategoryPublicId,
            'item_type' => 'asset',
        ])->assertNotFound();

        $category = $this->tenantRequest()->postJson('/api/v1/inventory/categories', [
            'name' => 'Tenant category',
        ])->assertCreated()->json('data');
        $item = $this->tenantRequest()->postJson('/api/v1/inventory/items', [
            'name' => 'Tenant item',
            'category_public_id' => $category['public_id'],
            'item_type' => 'asset',
        ])->assertCreated()->json('data');
        $this->withToken($this->token)->withHeader('X-Institution-ID', $this->otherInstitution->public_id)
            ->getJson('/api/v1/inventory/items')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(0, $this->itemQuantity($item['public_id']));

        $this->expectException(QueryException::class);
        DB::table('inventory_items')->insert([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'category_id' => $foreignCategory,
            'name' => 'Invalid direct insert',
            'item_type' => 'other',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_movement_rows_are_immutable_in_postgresql(): void
    {
        $category = $this->tenantRequest()->postJson('/api/v1/inventory/categories', [
            'name' => 'Furniture',
        ])->assertCreated()->json('data');
        $item = $this->tenantRequest()->postJson('/api/v1/inventory/items', [
            'name' => 'Desk',
            'category_public_id' => $category['public_id'],
            'item_type' => 'furniture',
        ])->assertCreated()->json('data');
        $movement = $this->tenantRequest()->postJson('/api/v1/inventory/adjustments', [
            'item_public_id' => $item['public_id'],
            'quantity_delta' => 2,
            'reason' => 'Opening count',
        ])->assertCreated()->json('data');

        $this->expectException(QueryException::class);
        DB::table('inventory_movements')->where('public_id', $movement['public_id'])->update(['reason' => 'Edited']);
    }

    public function test_postgresql_constraint_rejects_negative_stock(): void
    {
        $category = $this->tenantRequest()->postJson('/api/v1/inventory/categories', [
            'name' => 'Stock constraint',
        ])->assertCreated()->json('data');
        $item = $this->tenantRequest()->postJson('/api/v1/inventory/items', [
            'name' => 'Constrained item',
            'category_public_id' => $category['public_id'],
            'item_type' => 'other',
        ])->assertCreated()->json('data');

        $this->expectException(QueryException::class);
        DB::table('inventory_items')->where('public_id', $item['public_id'])->update(['quantity_on_hand' => -1]);
    }

    public function test_inventory_permission_is_required_to_read_or_manage(): void
    {
        $teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Inventory Teacher',
            'email' => 'inventory-teacher@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $teacher->id,
            'status' => 'active',
        ]);
        $role = Role::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'name' => 'No Inventory Access',
            'slug' => 'no-inventory-access',
            'is_system' => false,
            'created_by' => $this->admin->id,
        ]);
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        $this->assertFalse($membership->fresh()->hasPermission('inventory.read'));
        app('auth')->forgetGuards();
        $this->withToken($teacher->createToken('teacher')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/inventory/items')->assertForbidden();

        $accountant = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Inventory Accountant',
            'email' => 'inventory-accountant@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $accountantMembership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $accountant->id,
            'status' => 'active',
        ]);
        $accountantRole = Role::query()->where('institution_id', $this->institution->id)
            ->where('slug', 'accountant')->firstOrFail();
        $accountantMembership->roles()->attach($accountantRole->id, ['institution_id' => $this->institution->id]);
        app('auth')->forgetGuards();
        $accountantRequest = $this->withToken($accountant->createToken('accountant')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id);
        $accountantRequest->getJson('/api/v1/inventory/items')->assertOk();
        $accountantRequest->postJson('/api/v1/inventory/categories', ['name' => 'Denied category'])->assertForbidden();

        $stockManager = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Stock Manager',
            'email' => 'stock-manager@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $managerMembership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $stockManager->id,
            'status' => 'active',
        ]);
        $managerRole = Role::query()->where('institution_id', $this->institution->id)
            ->where('slug', 'inventory_manager')->firstOrFail();
        $managerMembership->roles()->attach($managerRole->id, ['institution_id' => $this->institution->id]);
        app('auth')->forgetGuards();
        $this->withToken($stockManager->createToken('stock-manager')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/inventory/categories', ['name' => 'Manager category'])->assertCreated();
    }

    private function createFixtures(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Inventory Admin',
            'email' => 'inventory-admin@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = $this->createInstitution('Inventory Institution', 'inventory-institution');
        $this->otherInstitution = $this->createInstitution('Other Inventory Institution', 'other-inventory');
        $this->seed(DatabaseSeeder::class);
        $role = Role::query()->where('institution_id', $this->institution->id)
            ->where('slug', 'institution_admin')->firstOrFail();
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $this->admin->id,
            'status' => 'active',
        ]);
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        $otherRole = Role::query()->where('institution_id', $this->otherInstitution->id)
            ->where('slug', 'institution_admin')->firstOrFail();
        $otherMembership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'user_id' => $this->admin->id,
            'status' => 'active',
        ]);
        $otherMembership->roles()->attach($otherRole->id, ['institution_id' => $this->otherInstitution->id]);
        $this->token = $this->admin->createToken('inventory-admin')->plainTextToken;
    }

    private function createInstitution(string $name, string $slug): Institution
    {
        return Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => $name,
            'slug' => $slug,
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
    }

    private function itemQuantity(string $publicId): int
    {
        return (int) DB::table('inventory_items')->where('public_id', $publicId)->value('quantity_on_hand');
    }

    private function tenantRequest()
    {
        return $this->withToken($this->token)->withHeader('X-Institution-ID', $this->institution->public_id);
    }
}
