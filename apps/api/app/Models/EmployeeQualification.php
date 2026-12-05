<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EmployeeQualification extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'employee_id',
        'qualification',
        'field_of_study',
        'institution_name',
        'year_completed',
        'result',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
