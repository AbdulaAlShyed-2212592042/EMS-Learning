<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EmployeeStatusHistory extends Model
{
    public $timestamps = false;

    protected $table = 'employee_status_history';

    protected $fillable = [
        'institution_id',
        'employee_id',
        'from_status',
        'to_status',
        'effective_on',
        'reason',
        'changed_by',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_on' => 'date',
            'occurred_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
