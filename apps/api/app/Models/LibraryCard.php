<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class LibraryCard extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'student_id',
        'card_number',
        'status',
        'expires_on',
    ];

    protected function casts(): array
    {
        return ['expires_on' => 'date'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(LibraryIssue::class, 'card_id');
    }
}
