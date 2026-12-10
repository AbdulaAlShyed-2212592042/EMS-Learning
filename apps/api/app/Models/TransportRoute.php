<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TransportRoute extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'name', 'vehicle_id', 'driver_id', 'status',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(TransportDriver::class);
    }

    public function stops(): HasMany
    {
        return $this->hasMany(TransportRouteStop::class, 'route_id')->orderBy('stop_order');
    }
}
