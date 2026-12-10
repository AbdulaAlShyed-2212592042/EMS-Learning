<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class LibraryIssue extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'card_id',
        'student_id',
        'book_id',
        'book_copy_id',
        'issued_at',
        'due_on',
        'returned_at',
        'late_fee_per_day_minor',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'due_on' => 'date',
            'returned_at' => 'datetime',
            'late_fee_per_day_minor' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(LibraryCard::class, 'card_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(LibraryBook::class, 'book_id');
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(LibraryBookCopy::class, 'book_copy_id');
    }

    public function fine(): HasOne
    {
        return $this->hasOne(LibraryFine::class, 'issue_id');
    }
}
