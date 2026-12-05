<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentAttendanceRecord extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'student_id',
        'enrollment_id',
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

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class);
    }
}
