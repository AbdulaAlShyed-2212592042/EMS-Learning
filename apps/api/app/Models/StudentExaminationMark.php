<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentExaminationMark extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'examination_id', 'examination_subject_id',
        'student_id', 'student_enrollment_id', 'marks_obtained', 'result_status',
        'remarks', 'workflow_status', 'entered_by', 'reviewed_by', 'submitted_at',
        'reviewed_at', 'review_reason',
    ];

    protected function casts(): array
    {
        return [
            'marks_obtained' => 'decimal:2',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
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

    public function examinationSubject(): BelongsTo
    {
        return $this->belongsTo(ExaminationSubject::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }
}
