<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AcademicClassLevel extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'code',
        'name',
        'name_bn',
        'sort_order',
        'status',
    ];

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function classes(): HasMany
    {
        return $this->hasMany(AcademicClass::class, 'academic_level_id');
    }
}
