<?php

namespace App\Services\Reports\MonthlyCommercial\Sync;

use App\Models\CommercialCommissionRosterMember;
use App\Models\CommercialDelegationSnapshot;
use App\Models\ContactCenterCommissionRosterMember;
use App\Models\SalesforceDelegationManagerHistory;
use App\Models\SalesforceOpportunity;
use App\Models\SalesforceUser;
use App\Services\Salesforce\SalesforceClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class SalesforceMonthlyUsersSyncService
{
    private const COMMERCIAL_PROFILES = [
        'Compra/Venta',
        'Comerciales Partner Community',
    ];

    private const DATASET_TIMEZONE = 'Europe/Madrid';

    private readonly SalesforceUserEmploymentDateFieldResolver $employmentDateResolver;

    public function __construct(
        private readonly SalesforceClient $client,
        private readonly ChangedRowUpsert $changedRowUpsert = new ChangedRowUpsert,
        ?SalesforceUserEmploymentDateFieldResolver $employmentDateResolver = null,
    ) {
        $this->employmentDateResolver = $employmentDateResolver
            ?? new SalesforceUserEmploymentDateFieldResolver($client);
    }

    public function sync(): array
    {
        $employmentDiscovery = $this->employmentDateResolver->discover();
        $employmentField = $this->safeEmploymentField(data_get($employmentDiscovery, 'approved_field.name'));
        $soql = $this->soql($employmentField);
        $records = collect($this->client->query($soql))->keyBy(fn (array $record): string => (string) data_get($record, 'Id'));
        $trackedIds = $this->trackedUserIds()->diff($records->keys())->values();
        $trackedRefreshQueries = 0;

        foreach ($trackedIds->chunk(100) as $ids) {
            $trackedRefreshQueries++;
            foreach ($this->client->query($this->trackedUsersSoql($ids, $employmentField)) as $record) {
                if (filled(data_get($record, 'Id'))) {
                    $records->put((string) data_get($record, 'Id'), $record);
                }
            }
        }

        $existingUsers = SalesforceUser::query()
            ->whereIn('salesforce_id', $records->keys()->all())
            ->get()
            ->keyBy(fn (SalesforceUser $user): string => (string) $user->salesforce_id);
        $values = [];

        foreach ($records as $record) {
            if (blank(data_get($record, 'Id'))) {
                continue;
            }

            $value = [
                'salesforce_id' => data_get($record, 'Id'),
                'name' => data_get($record, 'Name'),
                'email' => data_get($record, 'Email'),
                'created_date' => $this->parseDateTime(data_get($record, 'CreatedDate')),
                'profile_name' => data_get($record, 'Profile.Name'),
                'user_delegation' => data_get($record, 'USR_SEL_Delegacion__c'),
                'is_active' => (bool) data_get($record, 'IsActive', true),
                'commission_appraiser' => (bool) data_get($record, 'Comision_Tasador__c', false),
                'raw_payload' => json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];

            $existing = $existingUsers->get((string) data_get($record, 'Id'));
            $value['employment_date'] = $existing?->employment_date?->toDateString();
            $value['employment_date_field'] = $existing?->employment_date_field;
            $value['employment_date_source'] = $existing?->employment_date_source;
            $value['employment_date_synced_at'] = $existing?->employment_date_synced_at;
            $value['employment_date_evidence_status'] = $this->employmentEvidenceStatus(
                $employmentDiscovery,
                $employmentField,
                $employmentField === null ? null : data_get($record, $employmentField),
            );

            if ($employmentField !== null) {
                $rawEmploymentDate = data_get($record, $employmentField);
                $employmentDate = $this->parseDate($rawEmploymentDate);
                if ($employmentDate !== null) {
                    $employmentSource = 'salesforce.User.'.$employmentField;
                    $evidenceWasCurrent = $existing !== null
                        && $existing->employment_date?->toDateString() === $employmentDate
                        && $existing->employment_date_field === $employmentField
                        && $existing->employment_date_source === $employmentSource
                        && $existing->employment_date_evidence_status === 'approved';
                    $value['employment_date'] = $employmentDate;
                    $value['employment_date_field'] = $employmentField;
                    $value['employment_date_source'] = $employmentSource;
                    $value['employment_date_synced_at'] = $evidenceWasCurrent
                        ? $existing->employment_date_synced_at
                        : now();
                }
            }

            $values[] = $value;
        }

        $stats = ['inserted' => 0, 'updated' => 0, 'unchanged' => 0];
        foreach (array_chunk($values, 500) as $chunk) {
            $chunkStats = $this->changedRowUpsert->persist(SalesforceUser::class, $chunk, 'salesforce_id');
            foreach ($stats as $key => $value) {
                $stats[$key] += $chunkStats[$key];
            }
        }

        return [
            'soql' => $soql,
            'queried' => count($records),
            'saved' => count($values),
            'tracked_refresh_queries' => $trackedRefreshQueries,
            'employment_date_discovery' => $employmentDiscovery,
            ...$stats,
        ];
    }

    private function trackedUserIds(): Collection
    {
        $existingTrackedIds = SalesforceUser::query()
            ->where(function ($query): void {
                $query->whereIn('profile_name', self::COMMERCIAL_PROFILES)
                    ->orWhere('commission_appraiser', true)
                    ->orWhereIn('salesforce_id', CommercialDelegationSnapshot::query()
                        ->whereNull('observed_until')
                        ->select('salesforce_user_id'));

                if (Schema::hasTable('store_manager_commission_roster_members')) {
                    $query->orWhereIn('salesforce_id', CommercialCommissionRosterMember::query()
                        ->whereNotNull('salesforce_user_id')
                        ->select('salesforce_user_id'));
                }

                if (Schema::hasTable('salesforce_delegation_manager_history')) {
                    $query->orWhereIn('salesforce_id', SalesforceDelegationManagerHistory::query()
                        ->whereNotNull('manager_salesforce_user_id')
                        ->select('manager_salesforce_user_id'));
                }
            })
            ->pluck('salesforce_id');

        $externalTrackedIds = collect();
        if (Schema::hasTable('store_manager_commission_roster_members')) {
            $externalTrackedIds = $externalTrackedIds->merge(
                CommercialCommissionRosterMember::query()
                    ->whereNotNull('salesforce_user_id')
                    ->pluck('salesforce_user_id'),
            );
        }
        if (Schema::hasTable('salesforce_delegation_manager_history')) {
            $externalTrackedIds = $externalTrackedIds->merge(
                SalesforceDelegationManagerHistory::query()
                    ->whereNotNull('manager_salesforce_user_id')
                    ->pluck('manager_salesforce_user_id'),
            );
        }

        if (Schema::hasTable('salesforce_opportunities')) {
            $externalTrackedIds = $externalTrackedIds->merge(
                SalesforceOpportunity::query()
                    ->whereNotNull('owner_id')
                    ->distinct()
                    ->pluck('owner_id')
                    ->merge(
                        SalesforceOpportunity::query()
                            ->whereNotNull('shared_delivery_id')
                            ->distinct()
                            ->pluck('shared_delivery_id')
                    ),
            );
        }

        $contactCenterRosterIds = ContactCenterCommissionRosterMember::query()
            ->pluck('salesforce_user_id');

        return $existingTrackedIds
            ->merge($externalTrackedIds)
            ->merge($contactCenterRosterIds)
            ->filter()
            ->unique()
            ->values();
    }

    private function trackedUsersSoql(Collection $ids, ?string $employmentField = null): string
    {
        $employmentField = $this->safeEmploymentField($employmentField);
        $quotedIds = $ids
            ->map(fn (string $id): string => "'".str_replace("'", "\\'", $id)."'")
            ->implode(', ');

        $soql = <<<'SOQL'
SELECT
    Id,
    Name,
    Email,
    CreatedDate,
__EMPLOYMENT_DATE_FIELD__
    Profile.Name,
    USR_SEL_Delegacion__c,
    Comision_Tasador__c,
    IsActive
FROM User
WHERE Id IN (__USER_IDS__)
SOQL;

        return str_replace([
            '__USER_IDS__',
            '__EMPLOYMENT_DATE_FIELD__',
        ], [
            $quotedIds,
            $this->employmentFieldProjection($employmentField),
        ], $soql);
    }

    public function soql(?string $employmentField = null): string
    {
        $employmentField = $this->safeEmploymentField($employmentField);
        $soql = <<<'SOQL'
SELECT
    Id,
    Name,
    Email,
    CreatedDate,
__EMPLOYMENT_DATE_FIELD__
    Profile.Name,
    USR_SEL_Delegacion__c,
    Comision_Tasador__c,
    IsActive
FROM User
WHERE
    (
        Profile.Name = 'Comerciales Partner Community'
        OR Profile.Name = 'Compra/Venta'
        OR Comision_Tasador__c = true
    )
SOQL;

        return str_replace(
            '__EMPLOYMENT_DATE_FIELD__',
            $this->employmentFieldProjection($employmentField),
            $soql,
        );
    }

    private function parseDateTime(mixed $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseDate(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value)
                ->setTimezone(self::DATASET_TIMEZONE)
                ->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function employmentFieldProjection(?string $employmentField): string
    {
        if ($employmentField === null || strcasecmp($employmentField, 'CreatedDate') === 0) {
            return '';
        }

        return '    '.$employmentField.",\n";
    }

    private function employmentEvidenceStatus(array $discovery, ?string $employmentField, mixed $rawValue): string
    {
        if ($employmentField !== null) {
            if (blank($rawValue)) {
                return 'approved_missing_value';
            }

            return $this->parseDate($rawValue) === null
                ? 'approved_invalid_value'
                : 'approved';
        }

        return match ($discovery['status'] ?? null) {
            'ambiguous' => 'discovery_ambiguous',
            'not_found' => 'discovery_not_found',
            'unavailable' => 'discovery_unavailable',
            'approved_field_unavailable' => 'approved_field_unavailable',
            'candidate' => 'candidate_unapproved',
            default => 'employment_pending',
        };
    }

    private function safeEmploymentField(?string $field): ?string
    {
        return is_string($field) && preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $field) === 1
            ? $field
            : null;
    }
}
