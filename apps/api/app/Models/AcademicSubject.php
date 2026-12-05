<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AcademicSubject extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'department_id',
        'code',
        'name',
        'name_bn',
        'subject_type',
        'credit_hours',
        'status',
    ];

    protected function casts(): array
    {
        return ['credit_hours' => 'decimal:2'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(AcademicDepartment::class, 'department_id');
    }

    public function classAssignments(): HasMany
    {
        return $this->hasMany(AcademicClassSubject::class, 'subject_id');
    }
}
