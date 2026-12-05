<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Examination extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'academic_year_id', 'academic_session_id',
        'name', 'exam_type', 'starts_on', 'ends_on', 'status', 'instructions', 'created_by',
    ];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(ExaminationSubject::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ExaminationSchedule::class);
    }

    public function marks(): HasMany
    {
        return $this->hasMany(StudentExaminationMark::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(StudentExaminationResult::class);
    }
}
