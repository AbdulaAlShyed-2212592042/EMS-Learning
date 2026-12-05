<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FeePayment extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'student_id',
        'amount_minor',
        'currency',
        'method',
        'reference',
        'idempotency_key',
        'request_hash',
        'payment_date',
        'status',
        'reason',
        'recorded_by',
        'verified_by',
        'verified_at',
        'refunded_minor',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'refunded_minor' => 'integer',
            'payment_date' => 'date',
            'verified_at' => 'datetime',
        ];
    }
}
