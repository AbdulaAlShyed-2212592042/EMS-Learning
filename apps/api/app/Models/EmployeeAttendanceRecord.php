<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EmployeeAttendanceRecord extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'employee_id',
        'attendance_date',
        'status',
        'remarks',
        'recorded_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return ['attendance_date' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
