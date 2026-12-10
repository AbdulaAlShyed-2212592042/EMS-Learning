<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class SubscriptionPlan extends Model
{
    protected $fillable = [
        'public_id', 'code', 'name', 'price_minor', 'currency', 'billing_period',
        'trial_days', 'grace_days', 'student_limit', 'staff_limit', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'trial_days' => 'integer',
            'grace_days' => 'integer',
            'student_limit' => 'integer',
            'staff_limit' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
