<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class LibraryBook extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'category_id',
        'title',
        'author',
        'isbn',
        'total_copies',
        'available_copies',
        'issued_copies',
        'late_fee_per_day_minor',
    ];

    protected function casts(): array
    {
        return [
            'total_copies' => 'integer',
            'available_copies' => 'integer',
            'issued_copies' => 'integer',
            'late_fee_per_day_minor' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(LibraryCategory::class, 'category_id');
    }

    public function copies(): HasMany
    {
        return $this->hasMany(LibraryBookCopy::class, 'book_id');
    }
}
