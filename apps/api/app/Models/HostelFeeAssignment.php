<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class HostelFeeAssignment extends Model
{
    protected $fillable = ['public_id', 'institution_id', 'fee_configuration_id', 'student_id', 'assigned_at'];

    public function fee(): BelongsTo
    {
        return $this->belongsTo(HostelFeeConfiguration::class, 'fee_configuration_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
