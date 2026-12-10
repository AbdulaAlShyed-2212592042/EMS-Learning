<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

final class FinanceLedgerTransaction extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'transaction_type',
        'amount_minor',
        'currency',
        'occurred_on',
        'reference',
        'description',
        'status',
        'reversal_of_transaction_id',
        'created_by',
        'posted_by',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'status' => 'integer',
            'occurred_on' => 'date:Y-m-d',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $transaction): void {
            if ((int) $transaction->getOriginal('status') === 1) {
                throw new LogicException('Posted finance transactions are immutable; record a reversal instead.');
            }
        });

        static::deleting(static function (self $transaction): void {
            if ((int) $transaction->status === 1) {
                throw new LogicException('Posted finance transactions cannot be deleted.');
            }
        });
    }

    public function postings(): HasMany
    {
        return $this->hasMany(FinanceLedgerPosting::class, 'transaction_id');
    }
}
