<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class FeeAssignment extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'fee_category_id',
        'academic_year_id',
        'student_id',
        'class_id',
        'amount_minor',
        'starts_on',
        'ends_on',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FeeCategory::class, 'fee_category_id');
    }
}
