<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GradingRange extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'grading_system_id', 'min_percentage',
        'max_percentage', 'letter_grade', 'grade_point', 'is_pass', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'min_percentage' => 'decimal:2',
            'max_percentage' => 'decimal:2',
            'grade_point' => 'decimal:2',
            'is_pass' => 'boolean',
        ];
    }

    public function gradingSystem(): BelongsTo
    {
        return $this->belongsTo(GradingSystem::class);
    }
}
