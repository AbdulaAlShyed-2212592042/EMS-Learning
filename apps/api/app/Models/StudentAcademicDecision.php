<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class StudentAcademicDecision extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'student_id',
        'source_enrollment_id',
        'target_enrollment_id',
        'decision',
        'academic_result',
        'reason',
        'effective_on',
        'decided_by',
    ];

    protected function casts(): array
    {
        return ['effective_on' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function sourceEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'source_enrollment_id');
    }

    public function targetEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'target_enrollment_id');
    }

    public function failedSubjects(): HasMany
    {
        return $this->hasMany(StudentFailedSubject::class);
    }
}
