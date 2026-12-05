<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentFailedSubject extends Model
{
    protected $fillable = [
        'institution_id',
        'student_academic_decision_id',
        'subject_name',
        'assessment_name',
        'marks_obtained',
        'marks_total',
    ];

    protected function casts(): array
    {
        return [
            'marks_obtained' => 'decimal:2',
            'marks_total' => 'decimal:2',
        ];
    }

    public function decision(): BelongsTo
    {
        return $this->belongsTo(StudentAcademicDecision::class, 'student_academic_decision_id');
    }
}
