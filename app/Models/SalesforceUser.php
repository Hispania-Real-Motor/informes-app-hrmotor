<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesforceUser extends Model
{
    protected $fillable = [
        'salesforce_id',
        'name',
        'email',
        'created_date',
        'employment_date',
        'employment_date_field',
        'employment_date_source',
        'employment_date_synced_at',
        'employment_date_evidence_status',
        'profile_name',
        'user_delegation',
        'is_active',
        'commission_appraiser',
        'raw_payload',
    ];

    protected $casts = [
        'created_date' => 'datetime',
        'employment_date' => 'date',
        'employment_date_synced_at' => 'datetime',
        'is_active' => 'boolean',
        'commission_appraiser' => 'boolean',
        'raw_payload' => 'array',
    ];

    protected $hidden = [
        'employment_date',
        'employment_date_field',
        'employment_date_source',
        'employment_date_synced_at',
        'employment_date_evidence_status',
    ];
}
