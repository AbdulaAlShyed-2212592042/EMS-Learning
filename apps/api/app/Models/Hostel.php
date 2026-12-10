<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Hostel extends Model
{
    protected $fillable = ['public_id', 'institution_id', 'name', 'address', 'gender', 'status'];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(HostelRoom::class, 'hostel_id');
    }
}
