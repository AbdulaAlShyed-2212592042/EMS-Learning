<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Employee extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'user_id',
        'employee_number',
        'employee_type',
        'full_name',
        'full_name_bn',
        'gender',
        'date_of_birth',
        'phone',
        'email',
        'address',
        'department',
        'designation',
        'employment_type',
        'joined_on',
        'status',
        'photo_path',
    ];

    protected $hidden = [
        'photo_path',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'joined_on' => 'date',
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

    public function linkedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function employmentHistory(): HasMany
    {
        return $this->hasMany(EmployeeEmploymentHistory::class)
            ->orderByDesc('starts_on')
            ->orderByDesc('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(EmployeeStatusHistory::class)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(EmployeeQualification::class)->orderBy('id');
    }

    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(EmployeeTeachingAssignment::class)
            ->orderByDesc('starts_on')
            ->orderByDesc('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function leaveApplications(): HasMany
    {
        return $this->hasMany(EmployeeLeaveApplication::class)
            ->orderByDesc('starts_on')
            ->orderByDesc('id');
    }
}
