<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommercialDelegationSnapshot extends Model
{
    protected static function booted(): void
    {
        static::creating(function (self $snapshot): void {
            $snapshot->open_marker = $snapshot->observed_until === null ? 1 : null;
        });
    }

    protected $fillable = [
        'salesforce_user_id',
        'delegation',
        'delegation_source_value',
        'zone',
        'observed_from',
        'observed_until',
        'last_observed_at',
        'open_marker',
        'source',
    ];

    protected $casts = [
        'observed_from' => 'datetime',
        'observed_until' => 'datetime',
        'last_observed_at' => 'datetime',
        'open_marker' => 'integer',
    ];
}
