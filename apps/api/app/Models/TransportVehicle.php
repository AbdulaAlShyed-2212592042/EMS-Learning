<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TransportVehicle extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'registration_number', 'description', 'capacity', 'status',
    ];
}
