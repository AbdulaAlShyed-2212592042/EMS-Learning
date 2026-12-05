<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentScholarship extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'student_id',
        'academic_session_id',
        'name',
        'type',
        'amount_minor',
        'percentage',
        'currency',
        'effective_from',
        'expires_on',
        'status',
        'reason',
        'decision_reason',
        'created_by',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'expires_on' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }
}
