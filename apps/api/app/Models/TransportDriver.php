<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TransportDriver extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'full_name', 'phone', 'license_number', 'license_expires_on', 'status',
    ];

    protected function casts(): array
    {
        return ['license_expires_on' => 'date'];
    }
}
