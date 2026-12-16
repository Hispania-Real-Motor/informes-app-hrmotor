<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class CommercialCommissionFinancialAttribution extends Model
{
    protected $fillable = [
        'portfolio_key',
        'segment',
        'original_responsible_key',
        'original_responsible_label',
        'effective_responsible_key',
        'effective_responsible_label',
        'effective_responsible_email',
        'effective_from',
        'effective_until',
        'reason',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'effective_until' => 'date',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $attribution): void {
            if ($attribution->effective_until !== null
                && ! $attribution->effective_until->greaterThan($attribution->effective_from)) {
                throw ValidationException::withMessages([
                    'effective_until' => 'La fecha de fin exclusiva debe ser posterior a la fecha de inicio.',
                ]);
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(ReportUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(ReportUser::class, 'updated_by');
    }
}
