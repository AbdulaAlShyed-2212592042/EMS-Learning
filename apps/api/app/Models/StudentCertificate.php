<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentCertificate extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'student_id',
        'template_id',
        'certificate_number',
        'certificate_type',
        'issued_on',
        'snapshot',
        'status',
        'revoked_at',
        'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'snapshot' => 'array',
            'revoked_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(StudentCertificateTemplate::class, 'template_id');
    }
}
