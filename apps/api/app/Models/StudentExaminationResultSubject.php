<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentExaminationResultSubject extends Model
{
    protected $fillable = [
        'institution_id', 'result_id', 'examination_subject_id',
        'marks_obtained', 'full_marks', 'percentage', 'letter_grade',
        'grade_point', 'result_status', 'is_compulsory',
    ];

    protected function casts(): array
    {
        return [
            'marks_obtained' => 'decimal:2',
            'full_marks' => 'decimal:2',
            'percentage' => 'decimal:2',
            'grade_point' => 'decimal:2',
            'is_compulsory' => 'boolean',
        ];
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(StudentExaminationResult::class, 'result_id');
    }

    public function examinationSubject(): BelongsTo
    {
        return $this->belongsTo(ExaminationSubject::class);
    }
}
