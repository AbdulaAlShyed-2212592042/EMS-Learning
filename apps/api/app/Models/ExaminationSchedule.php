<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ExaminationSchedule extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'examination_id', 'examination_subject_id',
        'academic_class_id', 'academic_section_id', 'exam_date', 'starts_at',
        'ends_at', 'venue', 'instructions', 'status',
    ];

    protected function casts(): array
    {
        return ['exam_date' => 'date'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class);
    }

    public function examinationSubject(): BelongsTo
    {
        return $this->belongsTo(ExaminationSubject::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class, 'academic_class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(AcademicSection::class, 'academic_section_id');
    }
}
