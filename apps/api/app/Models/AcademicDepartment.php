<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AcademicDepartment extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'code',
        'name',
        'name_bn',
        'status',
    ];

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(AcademicSubject::class, 'department_id');
    }
}
