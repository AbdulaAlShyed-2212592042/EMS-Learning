<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AcademicClassSubject extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'academic_session_id',
        'class_id',
        'section_id',
        'subject_id',
        'is_compulsory',
        'credit_hours',
        'starts_on',
        'ends_on',
    ];

    protected function casts(): array
    {
        return [
            'is_compulsory' => 'boolean',
            'credit_hours' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(AcademicSection::class, 'section_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(AcademicSubject::class, 'subject_id');
    }
}
