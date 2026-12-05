<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class GradingSystem extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'name', 'pass_percentage', 'is_default', 'status',
    ];

    protected function casts(): array
    {
        return ['pass_percentage' => 'decimal:2', 'is_default' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function ranges(): HasMany
    {
        return $this->hasMany(GradingRange::class)->orderByDesc('sort_order');
    }
}
