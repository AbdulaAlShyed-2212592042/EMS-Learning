<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class FinanceAccount extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'account_type',
        'name',
        'reference',
        'currency',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'integer',
        ];
    }

    public function postings(): HasMany
    {
        return $this->hasMany(FinanceLedgerPosting::class, 'account_id');
    }
}
