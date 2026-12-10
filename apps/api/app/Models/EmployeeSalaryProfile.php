<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EmployeeSalaryProfile extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'employee_id',
        'monthly_salary_minor',
        'currency',
        'effective_from',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'monthly_salary_minor' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
