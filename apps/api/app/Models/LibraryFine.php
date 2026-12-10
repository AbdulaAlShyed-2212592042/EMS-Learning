<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class LibraryFine extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'public_id',
        'institution_id',
        'issue_id',
        'late_days',
        'amount_minor',
        'status',
        'assessed_at',
    ];

    protected function casts(): array
    {
        return [
            'late_days' => 'integer',
            'amount_minor' => 'integer',
            'assessed_at' => 'datetime',
        ];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(LibraryIssue::class, 'issue_id');
    }
}
