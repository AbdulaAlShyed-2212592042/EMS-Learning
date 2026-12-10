<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EmployeePayrollEntry extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'employee_id',
        'period_month',
        'base_salary_minor',
        'allowances_minor',
        'bonus_minor',
        'deductions_minor',
        'net_salary_minor',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'base_salary_minor' => 'integer',
            'allowances_minor' => 'integer',
            'bonus_minor' => 'integer',
            'deductions_minor' => 'integer',
            'net_salary_minor' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
