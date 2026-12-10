<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class StudentCertificateTemplate extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'certificate_type',
        'name',
        'content',
        'status',
    ];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(StudentCertificate::class, 'template_id');
    }
}
