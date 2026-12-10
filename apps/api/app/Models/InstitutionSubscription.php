<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InstitutionSubscription extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'plan_id', 'status', 'starts_on',
        'ends_on', 'grace_ends_on', 'read_only', 'auto_renew',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'grace_ends_on' => 'date',
            'read_only' => 'boolean',
            'auto_renew' => 'boolean',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }
}
