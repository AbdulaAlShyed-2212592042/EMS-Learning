<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class InstitutionBranch extends Model
{
    protected $fillable = [
        'public_id', 'institution_id', 'name', 'code', 'address',
        'phone', 'email', 'status',
    ];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
