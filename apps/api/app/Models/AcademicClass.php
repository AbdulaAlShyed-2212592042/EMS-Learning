<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AcademicClass extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'academic_level_id',
        'name',
        'level',
        'capacity',
        'status',
    ];

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function academicLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicClassLevel::class, 'academic_level_id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(AcademicSection::class, 'class_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'class_id');
    }

    public function subjectAssignments(): HasMany
    {
        return $this->hasMany(AcademicClassSubject::class, 'class_id');
    }

    public function classTeacherAssignments(): HasMany
    {
        return $this->hasMany(AcademicClassTeacherAssignment::class, 'class_id');
    }
}
