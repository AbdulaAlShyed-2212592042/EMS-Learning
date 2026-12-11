<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentInstitutionTransfer extends Model
{
    protected $fillable = [
        'public_id',
        'source_institution_id',
        'destination_institution_id',
        'source_student_id',
        'destination_student_id',
        'status',
        'snapshot',
        'consentor_name',
        'consented_at',
        'request_reason',
        'consent_attested_by',
        'requested_by',
        'source_approved_by',
        'source_approved_at',
        'destination_decided_by',
        'destination_decided_at',
        'decision_reason',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'consented_at' => 'date',
            'source_approved_at' => 'datetime',
            'destination_decided_at' => 'datetime',
        ];
    }

    public function sourceInstitution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'source_institution_id');
    }

    public function destinationInstitution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'destination_institution_id');
    }

    public function sourceStudent(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'source_student_id');
    }

    public function destinationStudent(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'destination_student_id');
    }
}
