<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EmployeeDocument extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'employee_id',
        'category',
        'original_name',
        'storage_path',
        'mime_type',
        'byte_size',
        'uploaded_by',
    ];

    protected $hidden = [
        'storage_path',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
