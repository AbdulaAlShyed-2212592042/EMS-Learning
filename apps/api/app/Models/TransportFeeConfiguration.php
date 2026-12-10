<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TransportFeeConfiguration extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'name', 'amount_minor', 'billing_period', 'currency', 'status',
    ];
}
