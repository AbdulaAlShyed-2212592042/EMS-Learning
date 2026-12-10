<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InstitutionSetting extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'locale',
        'date_format',
        'timezone',
        'currency',
        'receipt_footer',
    ];

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }
}
