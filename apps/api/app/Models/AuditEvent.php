<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class AuditEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'institution_id',
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'context',
        'ip_address',
        'user_agent',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $event): never {
            throw new LogicException('Audit events are append-only.');
        });

        static::deleting(static function (self $event): never {
            throw new LogicException('Audit events are append-only.');
        });
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
