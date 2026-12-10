<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryPurchase;
use App\Models\InventoryPurchaseLine;
use App\Models\InventorySupplier;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class InventoryService
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
    }

    public function suppliers(Institution $institution): array
    {
        return InventorySupplier::query()->where('institution_id', $institution->id)->orderBy('name')
            ->get()->map(fn (InventorySupplier $supplier): array => $this->supplierSummary($supplier))->all();
    }

    public function createSupplier(Institution $institution, User $actor, array $data, Request $request): array
    {
        return $this->uniqueWrite(function () use ($institution, $actor, $data, $request): array {
            $supplier = InventorySupplier::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'name' => trim($data['name']),
                'contact_name' => isset($data['contact_name']) ? trim($data['contact_name']) : null,
                'email' => $data['email'] ?? null,
                'phone' => isset($data['phone']) ? trim($data['phone']) : null,
                'address' => isset($data['address']) ? trim($data['address']) : null,
                'status' => $data['status'] ?? 'active',
            ]);
            $this->auditLogger->record('inventory.supplier.created', $actor, $institution, $supplier, [
                'status' => $supplier->status,
            ], $request);
            return $this->supplierSummary($supplier);
        });
    }

    public function categories(Institution $institution): array
    {
        return InventoryCategory::query()->where('institution_id', $institution->id)->orderBy('name')
            ->get()->map(fn (InventoryCategory $category): array => [
                'public_id' => $category->public_id,
                'name' => $category->name,
                'description' => $category->description,
            ])->all();
    }

    public function createCategory(Institution $institution, User $actor, array $data, Request $request): array
    {
        return $this->uniqueWrite(function () use ($institution, $actor, $data, $request): array {
            $category = InventoryCategory::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'name' => trim($data['name']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
            ]);
            $this->auditLogger->record('inventory.category.created', $actor, $institution, $category, [], $request);
            return ['public_id' => $category->public_id, 'name' => $category->name, 'description' => $category->description];
        });
    }

    public function items(Institution $institution): array
    {
        return InventoryItem::query()->with(['category', 'preferredSupplier'])
            ->where('institution_id', $institution->id)->orderBy('name')->get()
            ->map(fn (InventoryItem $item): array => $this->itemSummary($item))->all();
    }

    public function createItem(Institution $institution, User $actor, array $data, Request $request): array
    {
        return $this->uniqueWrite(function () use ($institution, $actor, $data, $request): array {
            $category = InventoryCategory::query()->where('institution_id', $institution->id)
                ->where('public_id', $data['category_public_id'])->first();
            if ($category === null) {
                throw new NotFoundHttpException('Inventory category not found.');
            }
            $supplier = null;
            if (! empty($data['preferred_supplier_public_id'])) {
                $supplier = InventorySupplier::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['preferred_supplier_public_id'])->first();
                if ($supplier === null) {
                    throw new NotFoundHttpException('Inventory supplier not found.');
                }
            }
            $item = InventoryItem::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'category_id' => $category->id,
                'preferred_supplier_id' => $supplier?->id,
                'name' => trim($data['name']),
                'sku' => isset($data['sku']) ? trim($data['sku']) : null,
                'item_type' => $data['item_type'],
                'unit' => trim($data['unit'] ?? 'piece'),
                'quantity_on_hand' => 0,
                'reorder_level' => $data['reorder_level'] ?? 0,
                'unit_cost_minor' => $data['unit_cost_minor'] ?? 0,
                'status' => $data['status'] ?? 'active',
            ]);
            $this->auditLogger->record('inventory.item.created', $actor, $institution, $item, [
                'item_type' => $item->item_type,
                'sku' => $item->sku,
            ], $request);
            return $this->itemSummary($item->load(['category', 'preferredSupplier']));
        });
    }

    public function purchases(Institution $institution): array
    {
        return InventoryPurchase::query()->with(['supplier', 'lines.item', 'movements.reversal'])
            ->where('institution_id', $institution->id)->orderByDesc('purchased_on')->orderByDesc('id')->get()
            ->map(fn (InventoryPurchase $purchase): array => $this->purchaseSummary($purchase))->all();
    }

    public function createPurchase(Institution $institution, User $actor, array $data, Request $request): array
    {
        try {
            $purchase = DB::transaction(function () use ($institution, $actor, $data, $request): InventoryPurchase {
                $supplier = null;
                if (! empty($data['supplier_public_id'])) {
                    $supplier = InventorySupplier::query()->where('institution_id', $institution->id)
                        ->where('public_id', $data['supplier_public_id'])->lockForUpdate()->first();
                    if ($supplier === null) {
                        throw new NotFoundHttpException('Inventory supplier not found.');
                    }
                    if ($supplier->status !== 'active') {
                        throw ValidationException::withMessages(['supplier_public_id' => 'An active supplier is required.']);
                    }
                }

                $items = InventoryItem::query()->where('institution_id', $institution->id)
                    ->whereIn('public_id', collect($data['lines'])->pluck('item_public_id'))
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('public_id');
                if ($items->count() !== count($data['lines'])) {
                    throw new NotFoundHttpException('One or more inventory items were not found.');
                }
                foreach ($data['lines'] as $line) {
                    $item = $items->get($line['item_public_id']);
                    if ($item->status !== 'active') {
                        throw ValidationException::withMessages(['lines' => 'Purchases can only be recorded for active items.']);
                    }
                    $this->assertStockAddition($item, (int) $line['quantity']);
                }

                $purchase = InventoryPurchase::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'supplier_id' => $supplier?->id,
                    'created_by' => $actor->id,
                    'purchased_on' => $data['purchased_on'],
                    'reference' => isset($data['reference']) ? trim($data['reference']) : null,
                    'note' => isset($data['note']) ? trim($data['note']) : null,
                ]);
                foreach ($data['lines'] as $line) {
                    $item = $items->get($line['item_public_id']);
                    $quantity = (int) $line['quantity'];
                    $lineModel = InventoryPurchaseLine::query()->create([
                        'public_id' => (string) Str::ulid(),
                        'institution_id' => $institution->id,
                        'purchase_id' => $purchase->id,
                        'item_id' => $item->id,
                        'quantity' => $quantity,
                        'unit_cost_minor' => $line['unit_cost_minor'],
                    ]);
                    $item->quantity_on_hand += $quantity;
                    $item->unit_cost_minor = $line['unit_cost_minor'];
                    $item->save();
                    $movement = $this->createMovement($institution, $actor, $item, [
                        'purchase_id' => $purchase->id,
                        'purchase_line_id' => $lineModel->id,
                        'movement_type' => 'purchase',
                        'quantity_delta' => $quantity,
                        'unit_cost_minor' => $line['unit_cost_minor'],
                        'reason' => 'Purchase '.$purchase->public_id,
                    ]);
                    $this->auditLogger->record('inventory.stock.received', $actor, $institution, $movement, [
                        'item_public_id' => $item->public_id,
                        'quantity_delta' => $quantity,
                        'purchase_public_id' => $purchase->public_id,
                    ], $request);
                }
                $this->auditLogger->record('inventory.purchase.created', $actor, $institution, $purchase, [
                    'line_count' => count($data['lines']),
                    'supplier_public_id' => $supplier?->public_id,
                ], $request);
                return $purchase->load(['supplier', 'lines.item', 'movements.reversal']);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('A duplicate inventory purchase entry was rejected.', $exception);
            }
            throw $exception;
        }
        return $this->purchaseSummary($purchase);
    }

    public function issueStock(Institution $institution, User $actor, array $data, Request $request): array
    {
        return $this->recordStockChange($institution, $actor, $data, 'issue', $request);
    }

    public function adjustStock(Institution $institution, User $actor, array $data, Request $request): array
    {
        return $this->recordStockChange($institution, $actor, $data, 'adjustment', $request);
    }

    public function movements(Institution $institution): array
    {
        return InventoryMovement::query()->with(['item', 'purchase', 'reversalOf'])
            ->where('institution_id', $institution->id)->orderByDesc('occurred_at')->orderByDesc('id')->limit(500)->get()
            ->map(fn (InventoryMovement $movement): array => $this->movementSummary($movement))->all();
    }

    public function reverseMovement(Institution $institution, User $actor, string $publicId, array $data, Request $request): array
    {
        try {
            return DB::transaction(function () use ($institution, $actor, $publicId, $data, $request): array {
                $original = InventoryMovement::query()->where('institution_id', $institution->id)
                    ->where('public_id', $publicId)->lockForUpdate()->first();
                if ($original === null) {
                    throw new NotFoundHttpException('Inventory movement not found.');
                }
                if ($original->movement_type === 'reversal') {
                    throw new ConflictHttpException('A reversal cannot itself be reversed.');
                }
                if (InventoryMovement::query()->where('institution_id', $institution->id)
                    ->where('reversal_of_id', $original->id)->exists()) {
                    throw new ConflictHttpException('This inventory movement has already been reversed.');
                }
                $item = InventoryItem::query()->where('institution_id', $institution->id)
                    ->whereKey($original->item_id)->lockForUpdate()->firstOrFail();
                $delta = -$original->quantity_delta;
                if ($item->quantity_on_hand + $delta < 0) {
                    throw new ConflictHttpException('The movement cannot be reversed because current stock is insufficient.');
                }
                if ($item->quantity_on_hand + $delta > 2147483647) {
                    throw new ConflictHttpException('The movement cannot be reversed because it would exceed the supported stock quantity.');
                }
                $item->quantity_on_hand += $delta;
                $item->save();
                $reversal = $this->createMovement($institution, $actor, $item, [
                    'reversal_of_id' => $original->id,
                    'movement_type' => 'reversal',
                    'quantity_delta' => $delta,
                    'unit_cost_minor' => $original->unit_cost_minor,
                    'reason' => trim($data['reason']),
                ]);
                $this->auditLogger->record('inventory.stock.reversed', $actor, $institution, $reversal, [
                    'reversed_movement_public_id' => $original->public_id,
                    'quantity_delta' => $delta,
                ], $request);
                return $this->movementSummary($reversal->load(['item', 'purchase']));
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('This inventory movement has already been reversed.', $exception);
            }
            throw $exception;
        }
    }

    private function recordStockChange(
        Institution $institution,
        User $actor,
        array $data,
        string $type,
        Request $request,
    ): array {
        return DB::transaction(function () use ($institution, $actor, $data, $type, $request): array {
            $item = InventoryItem::query()->where('institution_id', $institution->id)
                ->where('public_id', $data['item_public_id'])->lockForUpdate()->first();
            if ($item === null) {
                throw new NotFoundHttpException('Inventory item not found.');
            }
            if ($item->status !== 'active') {
                throw ValidationException::withMessages(['item_public_id' => 'Stock can only be changed for active items.']);
            }
            $delta = (int) $data['quantity_delta'];
            if ($type === 'issue') {
                $delta = -abs($delta);
                if ($item->quantity_on_hand + $delta < 0) {
                    throw new ConflictHttpException('The requested issue would create negative stock.');
                }
            } elseif ($item->quantity_on_hand + $delta < 0) {
                throw new ConflictHttpException('The adjustment would create negative stock.');
            } elseif ($item->quantity_on_hand + $delta > 2147483647) {
                throw ValidationException::withMessages(['quantity_delta' => 'The adjusted stock exceeds the supported quantity.']);
            }
            $item->quantity_on_hand += $delta;
            $item->save();
            $movement = $this->createMovement($institution, $actor, $item, [
                'movement_type' => $type,
                'quantity_delta' => $delta,
                'reason' => trim($data['reason']),
            ]);
            $this->auditLogger->record('inventory.stock.'.($type === 'issue' ? 'issued' : 'adjusted'), $actor, $institution, $movement, [
                'item_public_id' => $item->public_id,
                'quantity_delta' => $delta,
            ], $request);
            return $this->movementSummary($movement->load(['item', 'purchase']));
        });
    }

    private function createMovement(Institution $institution, User $actor, InventoryItem $item, array $data): InventoryMovement
    {
        return InventoryMovement::query()->create($data + [
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'item_id' => $item->id,
            'created_by' => $actor->id,
            'occurred_at' => now(),
        ]);
    }

    private function supplierSummary(InventorySupplier $supplier): array
    {
        return [
            'public_id' => $supplier->public_id,
            'name' => $supplier->name,
            'contact_name' => $supplier->contact_name,
            'email' => $supplier->email,
            'phone' => $supplier->phone,
            'address' => $supplier->address,
            'status' => $supplier->status,
        ];
    }

    private function itemSummary(InventoryItem $item): array
    {
        return [
            'public_id' => $item->public_id,
            'name' => $item->name,
            'sku' => $item->sku,
            'item_type' => $item->item_type,
            'unit' => $item->unit,
            'quantity_on_hand' => $item->quantity_on_hand,
            'reorder_level' => $item->reorder_level,
            'unit_cost_minor' => $item->unit_cost_minor,
            'status' => $item->status,
            'category' => ['public_id' => $item->category->public_id, 'name' => $item->category->name],
            'preferred_supplier' => $item->preferredSupplier === null ? null : [
                'public_id' => $item->preferredSupplier->public_id,
                'name' => $item->preferredSupplier->name,
            ],
        ];
    }

    private function purchaseSummary(InventoryPurchase $purchase): array
    {
        return [
            'public_id' => $purchase->public_id,
            'purchased_on' => $purchase->purchased_on->toDateString(),
            'reference' => $purchase->reference,
            'note' => $purchase->note,
            'supplier' => $purchase->supplier === null ? null : [
                'public_id' => $purchase->supplier->public_id,
                'name' => $purchase->supplier->name,
            ],
            'lines' => $purchase->lines->map(fn (InventoryPurchaseLine $line): array => [
                'public_id' => $line->public_id,
                'item_public_id' => $line->item->public_id,
                'item_name' => $line->item->name,
                'quantity' => $line->quantity,
                'unit_cost_minor' => $line->unit_cost_minor,
            ])->all(),
            'reversed' => $purchase->movements->every(fn (InventoryMovement $movement): bool => $movement->reversal !== null),
        ];
    }

    private function movementSummary(InventoryMovement $movement): array
    {
        $reversal = $movement->reversalOf;
        return [
            'public_id' => $movement->public_id,
            'item_public_id' => $movement->item->public_id,
            'item_name' => $movement->item->name,
            'movement_type' => $movement->movement_type,
            'quantity_delta' => $movement->quantity_delta,
            'unit_cost_minor' => $movement->unit_cost_minor,
            'reason' => $movement->reason,
            'occurred_at' => $movement->occurred_at->toIso8601String(),
            'purchase_public_id' => $movement->purchase?->public_id,
            'reversal_of_public_id' => $reversal?->public_id,
        ];
    }

    private function assertStockAddition(InventoryItem $item, int $quantity): void
    {
        if ($item->quantity_on_hand + $quantity > 2147483647) {
            throw ValidationException::withMessages(['lines' => 'The purchase exceeds the supported stock quantity.']);
        }
    }

    private function uniqueWrite(callable $callback): array
    {
        try {
            return DB::transaction($callback);
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('A record with the same name or SKU already exists.', $exception);
            }
            throw $exception;
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505';
    }
}
