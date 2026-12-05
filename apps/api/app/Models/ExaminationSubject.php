<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ExaminationSubject extends Model
{
    protected $table = 'examination_subjects';

    protected $fillable = [
        'public_id', 'institution_id', 'examination_id', 'academic_class_id',
        'academic_section_id', 'subject_id', 'full_marks', 'pass_marks',
        'theory_marks', 'practical_marks', 'internal_marks', 'is_compulsory',
    ];

    protected function casts(): array
    {
        return [
            'full_marks' => 'decimal:2',
            'pass_marks' => 'decimal:2',
            'theory_marks' => 'decimal:2',
            'practical_marks' => 'decimal:2',
            'internal_marks' => 'decimal:2',
            'is_compulsory' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class, 'academic_class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(AcademicSection::class, 'academic_section_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(AcademicSubject::class, 'subject_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ExaminationSchedule::class);
    }

    public function marks(): HasMany
    {
        return $this->hasMany(StudentExaminationMark::class);
    }
}
