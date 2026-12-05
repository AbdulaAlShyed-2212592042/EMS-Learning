<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AcademicSession extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'academic_year_id',
        'name',
        'starts_on',
        'ends_on',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function subjectAssignments(): HasMany
    {
        return $this->hasMany(AcademicClassSubject::class);
    }

    public function classTeacherAssignments(): HasMany
    {
        return $this->hasMany(AcademicClassTeacherAssignment::class);
    }
}
