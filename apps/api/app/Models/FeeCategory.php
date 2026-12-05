<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FeeCategory extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'name',
        'description',
        'frequency',
        'amount_minor',
        'currency',
        'due_day',
        'grace_days',
        'late_fee_minor',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'due_day' => 'integer',
            'grace_days' => 'integer',
            'late_fee_minor' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
