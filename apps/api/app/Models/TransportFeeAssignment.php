<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TransportFeeAssignment extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'fee_configuration_id', 'student_id', 'assigned_at',
    ];

    protected function casts(): array
    {
        return ['assigned_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function feeConfiguration(): BelongsTo
    {
        return $this->belongsTo(TransportFeeConfiguration::class, 'fee_configuration_id');
    }
}
