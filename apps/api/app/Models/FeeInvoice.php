<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FeeInvoice extends Model
{
    protected $fillable = [
        'public_id',
        'institution_id',
        'fee_assignment_id',
        'fee_category_id',
        'student_id',
        'academic_session_id',
        'academic_year_id',
        'class_id',
        'section_id',
        'category_name',
        'billing_period',
        'invoice_number',
        'currency',
        'amount_minor',
        'scholarship_discount_minor',
        'manual_discount_minor',
        'late_fee_minor',
        'total_minor',
        'settled_minor',
        'due_date',
        'grace_days',
        'late_fee_applied_at',
        'status',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'scholarship_discount_minor' => 'integer',
            'manual_discount_minor' => 'integer',
            'late_fee_minor' => 'integer',
            'total_minor' => 'integer',
            'settled_minor' => 'integer',
            'due_date' => 'date',
            'issued_at' => 'datetime',
            'late_fee_applied_at' => 'datetime',
        ];
    }
}
