<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StudentDocument extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'student_id',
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

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
