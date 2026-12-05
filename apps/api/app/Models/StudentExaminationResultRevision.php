<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentExaminationResultRevision extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'result_id', 'created_by',
        'reason', 'previous_snapshot', 'corrected_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'previous_snapshot' => 'array',
            'corrected_snapshot' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(StudentExaminationResult::class, 'result_id');
    }
}
