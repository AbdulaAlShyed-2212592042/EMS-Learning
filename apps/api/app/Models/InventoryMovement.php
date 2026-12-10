<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class InventoryMovement extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'item_id', 'purchase_id', 'purchase_line_id', 'reversal_of_id',
        'created_by', 'movement_type', 'quantity_delta', 'unit_cost_minor', 'reason', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['quantity_delta' => 'integer', 'unit_cost_minor' => 'integer', 'occurred_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchase::class, 'purchase_id');
    }

    public function purchaseLine(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchaseLine::class, 'purchase_line_id');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }
}
