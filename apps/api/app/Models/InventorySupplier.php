<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class InventorySupplier extends Model
{
    protected $fillable = ['public_id', 'institution_id', 'name', 'contact_name', 'email', 'phone', 'address', 'status'];

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(InventoryPurchase::class, 'supplier_id');
    }
}
