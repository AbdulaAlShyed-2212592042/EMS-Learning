<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InventoryPurchaseLine extends Model
{
    protected $fillable = ['public_id', 'institution_id', 'purchase_id', 'item_id', 'quantity', 'unit_cost_minor'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_cost_minor' => 'integer'];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchase::class, 'purchase_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }
}
