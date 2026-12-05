<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class StudentExaminationResult extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'examination_id', 'student_id',
        'student_enrollment_id', 'grading_system_id', 'total_obtained',
        'total_full_marks', 'percentage', 'gpa', 'overall_grade',
        'result_status', 'pass_fail_status', 'calculated_at', 'calculated_by',
        'published_at', 'published_by',
    ];

    protected function casts(): array
    {
        return [
            'total_obtained' => 'decimal:2',
            'total_full_marks' => 'decimal:2',
            'percentage' => 'decimal:2',
            'gpa' => 'decimal:2',
            'calculated_at' => 'datetime',
            'published_at' => 'datetime',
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

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    public function gradingSystem(): BelongsTo
    {
        return $this->belongsTo(GradingSystem::class);
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(StudentExaminationResultSubject::class, 'result_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(StudentExaminationResultRevision::class, 'result_id');
    }
}
