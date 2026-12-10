<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class HostelRoom extends Model
{
    protected $fillable = ['public_id', 'institution_id', 'hostel_id', 'room_number', 'bed_capacity', 'occupied_beds', 'status'];

    protected function casts(): array
    {
        return ['bed_capacity' => 'integer', 'occupied_beds' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function hostel(): BelongsTo
    {
        return $this->belongsTo(Hostel::class, 'hostel_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(HostelAllocation::class, 'room_id');
    }
}
