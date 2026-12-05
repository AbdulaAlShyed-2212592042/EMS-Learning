<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FeeRefund extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'fee_payment_id',
        'amount_minor',
        'status',
        'reason',
        'decision_reason',
        'requested_by',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'decided_at' => 'datetime',
        ];
    }
}
