<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Student extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'student_number',
        'full_name',
        'full_name_bn',
        'gender',
        'date_of_birth',
        'birth_registration_number',
        'phone',
        'email',
        'address',
        'photo_path',
        'status',
        'admitted_at',
        'withdrawn_at',
    ];

    protected $hidden = [
        'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'admitted_at' => 'datetime',
            'withdrawn_at' => 'datetime',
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

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardians')
            ->withPivot(['relationship', 'is_primary'])
            ->withTimestamps();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)
            ->orderByDesc('started_on')
            ->orderByDesc('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(StudentStatusHistory::class)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    public function academicDecisions(): HasMany
    {
        return $this->hasMany(StudentAcademicDecision::class)
            ->orderByDesc('effective_on')
            ->orderByDesc('id');
    }

    public function previousSchoolRecords(): HasMany
    {
        return $this->hasMany(StudentPreviousSchoolRecord::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function scholarships(): HasMany
    {
        return $this->hasMany(StudentScholarship::class)
            ->orderByDesc('effective_from')
            ->orderByDesc('id');
    }
}
