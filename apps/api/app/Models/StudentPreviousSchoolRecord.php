<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentPreviousSchoolRecord extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'student_id',
        'institution_name',
        'class_name',
        'academic_year',
        'examination_name',
        'result',
        'notes',
        'document_id',
        'recorded_by',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(StudentDocument::class, 'document_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
