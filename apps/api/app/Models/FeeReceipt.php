<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

final class FeeReceipt extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'fee_payment_id',
        'receipt_number',
        'amount_minor',
        'currency',
        'snapshot',
        'issued_at',
        'issued_by',
        'status',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'snapshot' => 'array',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (FeeReceipt $receipt): void {
            if ($receipt->isDirty([
                'institution_id',
                'fee_payment_id',
                'receipt_number',
                'amount_minor',
                'currency',
                'snapshot',
                'issued_at',
                'issued_by',
            ])) {
                throw new LogicException('Issued receipt details are immutable.');
            }
        });

        static::deleting(static function (): never {
            throw new LogicException('Issued receipts cannot be deleted.');
        });
    }
}
