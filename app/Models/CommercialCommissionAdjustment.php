<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommercialCommissionAdjustment extends Model
{
    protected $fillable = [
        'operation_id', 'idempotency_key', 'original_month', 'application_month', 'amount', 'reason', 'status',
        'created_by', 'authorized_by', 'authorized_at', 'authorization_reason', 'authorization_reference',
        'applied_at', 'applied_by', 'application_reference', 'source_context',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'authorized_at' => 'datetime',
        'applied_at' => 'datetime',
        'source_context' => 'array',
    ];
}
