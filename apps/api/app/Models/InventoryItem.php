<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class InventoryItem extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'category_id', 'preferred_supplier_id', 'name', 'sku',
        'item_type', 'unit', 'quantity_on_hand', 'reorder_level', 'unit_cost_minor', 'status',
    ];

    protected function casts(): array
    {
        return [
            'quantity_on_hand' => 'integer',
            'reorder_level' => 'integer',
            'unit_cost_minor' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'category_id');
    }

    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(InventorySupplier::class, 'preferred_supplier_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'item_id');
    }
}
