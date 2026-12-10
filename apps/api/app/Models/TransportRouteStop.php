<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TransportRouteStop extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'route_id', 'stop_order', 'name', 'address',
    ];
}
