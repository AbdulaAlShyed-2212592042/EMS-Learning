<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class InventoryPurchase extends Model
{
    protected $fillable = ['public_id', 'institution_id', 'supplier_id', 'created_by', 'purchased_on', 'reference', 'note'];

    protected function casts(): array
    {
        return ['purchased_on' => 'date'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InventorySupplier::class, 'supplier_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryPurchaseLine::class, 'purchase_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'purchase_id');
    }
}
