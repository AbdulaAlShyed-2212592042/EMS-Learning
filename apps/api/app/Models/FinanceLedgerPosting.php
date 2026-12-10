<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

final class FinanceLedgerPosting extends Model
{
    protected $fillable = [
        'institution_id',
        'transaction_id',
        'account_id',
        'debit_minor',
        'credit_minor',
    ];

    protected function casts(): array
    {
        return [
            'debit_minor' => 'integer',
            'credit_minor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        $ensureDraft = static function (self $posting): void {
            $transaction = FinanceLedgerTransaction::query()->find($posting->transaction_id);
            if ($transaction && (int) $transaction->status === 1) {
                throw new LogicException('Postings for a posted finance transaction are immutable.');
            }
        };
        static::updating($ensureDraft);
        static::deleting($ensureDraft);
    }
}
