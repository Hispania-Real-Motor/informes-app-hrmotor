<?php

namespace App\Services\Reports\CommercialCommissions\Sync;

use App\Models\CommercialCommissionRosterMember;
use App\Models\CommercialDelegationSnapshot;
use App\Models\SalesforceUser;
use App\Services\Operations\OperationalAlertService;
use App\Services\Reports\CommercialCommissions\StoreManagerCommissionTargetService;
use App\Services\Reports\CommercialCommissions\StoreManagerTeamRosterEvidenceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reconstructs Store Manager roster evidence from the local Salesforce
 * replica. It never uses the current User assignment as a historical
 * substitute: only CommercialDelegationSnapshot intervals are persisted.
 */
class SalesforceStoreManagerRosterSyncService
{
    private const DATASET_TIMEZONE = 'Europe/Madrid';

    private const COMMAND_SOURCE = 'salesforce:sync-monthly-commercial';

    public function __construct(
        private readonly StoreManagerCommissionTargetService $targets,
        private readonly StoreManagerTeamRosterEvidenceService $evidence,
        private readonly OperationalAlertService $alerts,
    ) {}

    /**
     * Synchronize only the calendar months intersecting the requested window.
     * The scheduler passes a short incremental window; an explicit --from/--to
     * window is the controlled mechanism for a historical reconstruction.
     *
     * @return array<string, mixed>
     */
    public function sync(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $result = [
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'months_processed' => 0,
            'months' => [],
            'inserted' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'verified_rows' => 0,
            'provisional_rows' => 0,
            'conflicts' => 0,
            'unresolved' => [],
            'protected_months' => [],
            'targetless_months' => [],
        ];

        $requiredSchema = [
            'commercial_delegation_snapshots' => ['delegation_source_value', 'last_observed_at'],
            'salesforce_users' => [],
            'store_manager_commission_roster_members' => [],
        ];
        $missingSchema = [];
        foreach ($requiredSchema as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $missingSchema[] = $table;

                continue;
            }
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    $missingSchema[] = $table.'.'.$column;
                }
            }
        }
        if ($missingSchema !== []) {
            $this->alerts->open(
                'store_manager_roster_sync_technical',
                'high',
                self::COMMAND_SOURCE,
                'schema:'.hash('sha256', implode('|', $missingSchema)),
                'La sincronización técnica del roster no puede ejecutarse porque falta su esquema requerido.',
                ['missing_schema' => $missingSchema],
            );

            return $result + [
                'status' => 'technical_failure',
                'technical_reason' => 'schema_missing',
                'missing_schema' => $missingSchema,
            ];
        }

        $month = $this->monthStart($from);
        $periodEnd = $to->setTimezone(self::DATASET_TIMEZONE);
        while ($month->lessThan($periodEnd)) {
            $monthKey = $month->format('Y-m');
            try {
                $monthResult = $this->syncMonth($month);
            } catch (\Throwable $exception) {
                report($exception);
                try {
                    $this->alerts->open(
                        'store_manager_roster_sync_technical',
                        'high',
                        self::COMMAND_SOURCE,
                        'month:'.hash('sha256', $monthKey.'|'.$exception::class),
                        'La sincronización técnica del roster no pudo persistir el mes indicado.',
                        [
                            'month' => $monthKey,
                            'exception_type' => $exception::class,
                        ],
                    );
                } catch (\Throwable $alertException) {
                    report($alertException);
                }

                return $result + [
                    'status' => 'technical_failure',
                    'technical_reason' => 'exception',
                    'failed_month' => $monthKey,
                ];
            }

            $result['months_processed']++;
            $result['months'][$monthKey] = collect($monthResult)
                ->except(['diagnostics'])
                ->all();

            foreach (['inserted', 'updated', 'unchanged', 'verified_rows', 'provisional_rows', 'conflicts'] as $counter) {
                $result[$counter] += (int) ($monthResult[$counter] ?? 0);
            }
            foreach ($monthResult['unresolved'] ?? [] as $reason => $count) {
                $result['unresolved'][$reason] = ($result['unresolved'][$reason] ?? 0) + (int) $count;
            }
            if (($monthResult['status'] ?? null) === 'protected') {
                $result['protected_months'][] = $monthKey;
            }
            if (($monthResult['status'] ?? null) === 'no_targets') {
                $result['targetless_months'][] = $monthKey;
            }

            foreach ($monthResult['diagnostics'] ?? [] as $diagnostic) {
                $this->openDiagnostic($diagnostic);
            }

            $month = $month->addMonthNoOverflow();
        }

        return $result + ['status' => 'completed'];
    }

    /** @return array<string, mixed> */
    private function syncMonth(CarbonImmutable $month): array
    {
        $monthKey = $month->format('Y-m');
        $monthStart = $month->startOfMonth()->utc();
        $monthEnd = $month->addMonthNoOverflow()->startOfMonth()->utc();
        $targets = $this->targets->forMonth($month);

        $base = [
            'month' => $monthKey,
            'target_count' => count($targets),
            'inserted' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'verified_rows' => 0,
            'provisional_rows' => 0,
            'conflicts' => 0,
            'unresolved' => [],
            'diagnostics' => [],
        ];

        if ($targets === []) {
            return $base + ['status' => 'no_targets'];
        }

        if ($this->evidence->hasDefinitiveDelegationClosure($monthKey)) {
            return $base + ['status' => 'protected'];
        }

        $targetKeys = collect($targets)
            ->map(fn (array $target): string => $this->targets->normalizeKey((string) ($target['store_key'] ?? '')))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $targetByKey = collect($targets)->keyBy(
            fn (array $target): string => $this->targets->normalizeKey((string) ($target['store_key'] ?? '')),
        );

        $snapshotColumns = [
            'id',
            'salesforce_user_id',
            'delegation',
            'zone',
            'observed_from',
            'observed_until',
            'last_observed_at',
            'source',
        ];
        $snapshotColumns[] = 'delegation_source_value';

        $snapshots = CommercialDelegationSnapshot::query()
            ->where('observed_from', '<', $monthEnd)
            ->where(fn ($query) => $query->whereNull('observed_until')->orWhere('observed_until', '>', $monthStart))
            ->orderBy('salesforce_user_id')
            ->orderBy('observed_from')
            ->get($snapshotColumns);
        $users = SalesforceUser::query()
            ->whereIn('salesforce_id', $snapshots->pluck('salesforce_user_id')->filter()->unique()->values()->all())
            ->get(['salesforce_id', 'name', 'user_delegation'])
            ->keyBy('salesforce_id');

        return DB::transaction(function () use ($base, $snapshots, $users, $month, $monthStart, $monthEnd, $targetKeys, $targetByKey): array {
            $result = $base;
            $closedMonth = CarbonImmutable::now('UTC')->greaterThanOrEqualTo($monthEnd);
            $monthKey = $month->format('Y-m');
            $snapshotUserIds = $snapshots->pluck('salesforce_user_id')->filter()->unique()->values();
            $rosterRows = $snapshotUserIds->isEmpty()
                ? collect()
                : CommercialCommissionRosterMember::query()
                    ->where('month', $monthKey)
                    ->whereIn('salesforce_user_id', $snapshotUserIds->all())
                    ->lockForUpdate()
                    ->get();
            $rosterByIdentity = $rosterRows->keyBy(fn (CommercialCommissionRosterMember $row): string => $this->rosterIdentityKey($row));
            $rosterByUser = $rosterRows->groupBy('salesforce_user_id');

            $snapshots->groupBy('salesforce_user_id')->each(function (Collection $userSnapshots, string $userId) use (&$result, &$rosterByIdentity, &$rosterByUser, $users, $month, $monthStart, $monthEnd, $targetKeys, $targetByKey, $closedMonth): void {
                $user = $users->get($userId);
                $evaluations = $userSnapshots
                    ->map(fn (CommercialDelegationSnapshot $snapshot): array => $this->evaluateSnapshot(
                        $snapshot,
                        $monthStart,
                        $monthEnd,
                        $targetKeys,
                        $targetByKey,
                    ))
                    ->filter(fn (array $evaluation): bool => $evaluation['interval_end']->greaterThan($evaluation['interval_start']))
                    ->sortBy(fn (array $evaluation): string => $evaluation['interval_start']->toIso8601String())
                    ->values();
                $assessment = $this->assessCoverage($evaluations, $monthStart, $monthEnd, $closedMonth);

                if ($user === null) {
                    $this->addUnresolved($result, 'missing_local_identity');
                    foreach ($evaluations as $evaluation) {
                        $this->addDiagnostic($result, $month, $userId, $evaluation, 'missing_local_identity');
                    }

                    return;
                }

                if (blank($user->name)) {
                    $this->addUnresolved($result, 'missing_local_name');
                    foreach ($evaluations as $evaluation) {
                        $this->addDiagnostic($result, $month, $userId, $evaluation, 'missing_local_name');
                    }

                    return;
                }

                if ($this->isStructuralCoverageReason($assessment['reason'] ?? null)) {
                    $reason = (string) $assessment['reason'];
                    $this->addUnresolved($result, $reason);
                    $evaluation = $evaluations->first();
                    if ($evaluation !== null) {
                        $this->addDiagnostic($result, $month, $userId, $evaluation, $reason);
                    }
                }

                foreach ($evaluations as $evaluation) {
                    $source = $evaluation['roster_source'];
                    $targetKey = $evaluation['resolution']['store_key'] ?? null;
                    if ($source === null || $targetKey === null) {
                        $reason = $evaluation['resolution']['reason'] ?? 'unresolved_store';
                        $this->addUnresolved($result, $reason);
                        $this->addDiagnostic($result, $month, $userId, $evaluation, $reason);

                        continue;
                    }

                    $historyVerified = $assessment['verified'] === true
                        && $assessment['target_key'] === $targetKey;
                    $target = $targetByKey->get($targetKey);
                    if (! is_array($target)) {
                        $this->addUnresolved($result, 'target_not_authorized');
                        $this->addDiagnostic($result, $month, $userId, $evaluation, 'target_not_authorized');

                        continue;
                    }

                    try {
                        $validated = $this->evidence->validate([
                            'month' => $month->format('Y-m'),
                            'delegation_name' => (string) ($target['store_name'] ?? ''),
                            'salesforce_user_id' => (string) $user->salesforce_id,
                            'member_name' => (string) $user->name,
                            'coverage_from' => $evaluation['coverage_from']->toDateTimeString(),
                            'coverage_to' => $evaluation['coverage_to']?->toDateTimeString(),
                            'source' => $source,
                            'evidence_reference' => 'commercial_delegation_snapshot:'.$evaluation['snapshot']->id,
                            'recorded_by' => StoreManagerTeamRosterEvidenceService::AUTOMATIC_ACTOR,
                            'history_verified' => $historyVerified,
                        ], $targetKeys, $user);
                        $recorded = $this->evidence->recordAutomatic(
                            $validated,
                            $rosterByIdentity->get($this->rosterIdentityKey($validated)),
                            lookupExisting: false,
                        );
                        $rosterByIdentity->put(
                            $this->rosterIdentityKey($validated),
                            $recorded['member'],
                        );
                        $rosterByUser->put(
                            $userId,
                            $rosterByUser->get($userId, collect())
                                ->reject(fn (CommercialCommissionRosterMember $row): bool => $row->getKey() === $recorded['member']->getKey())
                                ->push($recorded['member'])
                                ->values(),
                        );
                        $result[$recorded['action']]++;
                        $result[$historyVerified ? 'verified_rows' : 'provisional_rows']++;
                    } catch (ValidationException) {
                        $result['conflicts']++;
                        $this->addUnresolved($result, 'automatic_evidence_conflict');
                        $this->addDiagnostic($result, $month, $userId, $evaluation, 'automatic_evidence_conflict');
                    }
                }

                $storedRows = $rosterByUser->get($userId, collect());
                if ($this->hasContradictoryCoverage($storedRows)) {
                    $result['conflicts']++;
                    $this->addUnresolved($result, 'contradictory_roster_evidence');
                    $evaluation = $evaluations->first();
                    if ($evaluation !== null) {
                        $this->addDiagnostic($result, $month, $userId, $evaluation, 'contradictory_roster_evidence');
                    }
                }
            });

            return $result + ['status' => 'completed'];
        });
    }

    /** @return array<string, mixed> */
    private function evaluateSnapshot(
        CommercialDelegationSnapshot $snapshot,
        CarbonImmutable $monthStart,
        CarbonImmutable $monthEnd,
        array $targetKeys,
        Collection $targetByKey,
    ): array {
        // Eloquent date casts use the application timezone for presentation;
        // the snapshot table stores UTC strings. Read the raw values here so
        // a Europe/Madrid boundary is not shifted a second time during the
        // monthly coverage assessment.
        $observedFrom = $this->snapshotDate($snapshot, 'observed_from');
        $observedUntil = $this->snapshotDate($snapshot, 'observed_until');
        $lastObservedAt = $this->snapshotDate($snapshot, 'last_observed_at');
        if ($observedFrom === null) {
            return [
                'snapshot' => $snapshot,
                'interval_start' => $monthStart,
                'interval_end' => $monthStart,
                'roster_source' => null,
                'resolution' => [
                    'status' => 'invalid_interval',
                    'store_key' => null,
                    'reason' => 'invalid_snapshot_start',
                ],
            ];
        }
        $intervalStart = $observedFrom->greaterThan($monthStart) ? $observedFrom : $monthStart;
        $intervalEnd = $observedUntil === null || $observedUntil->greaterThan($monthEnd) ? $monthEnd : $observedUntil;
        $historicalThrough = $observedUntil ?? $lastObservedAt;
        $evidenceEnd = $historicalThrough ?? $observedFrom;
        $rosterCoverageTo = $observedUntil !== null
            || ($lastObservedAt !== null && $lastObservedAt->greaterThan($monthStart))
            ? $historicalThrough
            : null;
        $rosterSource = $this->rosterSource((string) $snapshot->source);
        $sourceValue = trim((string) ($snapshot->delegation_source_value ?? ''));

        $resolution = $this->resolveStore(
            $snapshot,
            $sourceValue,
            $targetKeys,
            $targetByKey,
        );
        if ($rosterSource === null) {
            $resolution = [
                'status' => 'unknown_source',
                'store_key' => null,
                'reason' => 'snapshot_source_not_supported',
            ];
        }

        return [
            'snapshot' => $snapshot,
            'coverage_from' => $observedFrom,
            'coverage_to' => $rosterCoverageTo,
            'historical_through' => $historicalThrough,
            'evidence_end' => $evidenceEnd,
            'historical_through_month_end' => $historicalThrough?->greaterThanOrEqualTo($monthEnd) === true,
            'snapshot_closed' => $observedUntil !== null,
            'interval_start' => $intervalStart,
            'interval_end' => $intervalEnd,
            'roster_source' => $rosterSource,
            'resolution' => $resolution,
        ];
    }

    /** @param Collection<int, array<string, mixed>> $evaluations @return array{verified: bool, target_key: string|null, reason: string|null} */
    private function assessCoverage(Collection $evaluations, CarbonImmutable $monthStart, CarbonImmutable $monthEnd, bool $closedMonth): array
    {
        $cursor = $monthStart;
        $previousEnd = null;
        $targetKeys = [];
        $reason = null;

        foreach ($evaluations as $evaluation) {
            $start = $evaluation['interval_start'];
            $end = $evaluation['interval_end'];
            if (($evaluation['snapshot_closed'] ?? false) !== true
                && ($evaluation['historical_through'] ?? null) === null) {
                $reason ??= 'open_snapshot_without_followup';
            } elseif (($evaluation['snapshot_closed'] ?? false) !== true
                && ($evaluation['historical_through_month_end'] ?? false) !== true) {
                $reason ??= 'open_snapshot_observed_before_month_end';
            }
            if ($previousEnd !== null && $start->lessThan($previousEnd)) {
                $reason ??= 'overlapping_snapshot_intervals';
            }
            if ($start->greaterThan($cursor)) {
                $reason ??= 'incomplete_history';
            }
            if (($evaluation['resolution']['status'] ?? null) !== 'matched') {
                $reason ??= $evaluation['resolution']['reason'] ?? 'unresolved_store';
            } else {
                $targetKeys[] = (string) $evaluation['resolution']['store_key'];
            }
            $evidenceEnd = $evaluation['evidence_end'] ?? $end;
            $boundedEvidenceEnd = $evidenceEnd->greaterThan($monthEnd) ? $monthEnd : $evidenceEnd;
            if ($boundedEvidenceEnd->greaterThan($cursor)) {
                $cursor = $boundedEvidenceEnd;
            }
            $previousEnd = $previousEnd === null || $end->greaterThan($previousEnd) ? $end : $previousEnd;
        }

        if ($evaluations->isEmpty() || $cursor->lessThan($monthEnd)) {
            $reason ??= 'incomplete_history';
        }
        if (count(array_unique($targetKeys)) !== 1) {
            $reason ??= 'contradictory_store_history';
        }
        if (! $closedMonth) {
            $reason ??= 'period_not_closed';
        }

        return [
            'verified' => $reason === null,
            'target_key' => count(array_unique($targetKeys)) === 1 ? (string) $targetKeys[0] : null,
            'reason' => $reason,
        ];
    }

    /** @return array<string, mixed> */
    private function resolveStore(
        CommercialDelegationSnapshot $snapshot,
        string $sourceValue,
        array $targetKeys,
        Collection $targetByKey,
    ): array {
        $snapshotDelegation = trim((string) ($snapshot->delegation ?? ''));
        if ($sourceValue === '' && $snapshotDelegation === '') {
            return ['status' => 'missing', 'store_key' => null, 'reason' => 'missing_delegation'];
        }

        // Historical snapshots created before the raw source was persisted
        // cannot distinguish the old Málaga normalization from the ambiguous
        // Salesforce value "Malga". Keep those intervals visible as pending.
        if ($sourceValue === '' && $this->isLegacyMalagaValue($snapshotDelegation)) {
            return ['status' => 'ambiguous', 'store_key' => null, 'reason' => 'legacy_malaga_source_missing'];
        }

        $label = $sourceValue !== '' ? $sourceValue : $snapshotDelegation;
        $delegationId = preg_match('/^a00[a-z0-9]{12}(?:[a-z0-9]{3})?$/i', $label) === 1 ? $label : null;
        $delegationName = $delegationId === null ? $label : null;
        $resolution = $this->targets->resolvePhysicalStore($delegationId, $delegationName, $targetKeys);
        if (($resolution['status'] ?? null) !== 'matched' || blank($resolution['store_key'] ?? null)) {
            return [
                'status' => (string) ($resolution['status'] ?? 'unknown'),
                'store_key' => null,
                'reason' => $this->resolutionReason($resolution),
            ];
        }

        $key = $this->targets->normalizeKey((string) $resolution['store_key']);
        if (! $targetByKey->has($key)) {
            return ['status' => 'not_target', 'store_key' => null, 'reason' => 'target_not_authorized'];
        }

        return [
            'status' => 'matched',
            'store_key' => $key,
            'reason' => null,
        ];
    }

    private function rosterSource(string $snapshotSource): ?string
    {
        return match ($snapshotSource) {
            StoreManagerTeamRosterEvidenceService::SOURCE_SALESFORCE_OBSERVED => StoreManagerTeamRosterEvidenceService::SOURCE_SALESFORCE_OBSERVED,
            StoreManagerTeamRosterEvidenceService::SOURCE_SALESFORCE_BOOTSTRAP => StoreManagerTeamRosterEvidenceService::SOURCE_SALESFORCE_BOOTSTRAP,
            default => null,
        };
    }

    private function isLegacyMalagaValue(string $value): bool
    {
        return Str::of($value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->trim()
            ->value() === 'malaga';
    }

    /** @param array<string, mixed> $resolution */
    private function resolutionReason(array $resolution): string
    {
        return match ((string) ($resolution['status'] ?? 'unknown')) {
            'ambiguous' => 'ambiguous_store',
            'contradiction' => 'contradictory_store_evidence',
            'missing' => 'missing_delegation',
            'not_target' => 'target_not_authorized',
            default => 'unresolved_store',
        };
    }

    /** @param Collection<int, CommercialCommissionRosterMember> $rows */
    private function hasContradictoryCoverage(Collection $rows): bool
    {
        foreach ($rows->values() as $index => $left) {
            foreach ($rows->slice($index + 1) as $right) {
                if ($left->delegation_key === $right->delegation_key) {
                    continue;
                }

                if ($this->intervalsOverlap($left->toArray(), $right->toArray())) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isStructuralCoverageReason(mixed $reason): bool
    {
        return in_array($reason, [
            'incomplete_history',
            'overlapping_snapshot_intervals',
            'contradictory_store_history',
            'open_snapshot_without_followup',
            'open_snapshot_observed_before_month_end',
            'period_not_closed',
        ], true);
    }

    private function rosterIdentityKey(array|CommercialCommissionRosterMember $row): string
    {
        $coverageFrom = $row instanceof CommercialCommissionRosterMember
            ? $row->getRawOriginal('coverage_from')
            : ($row['coverage_from'] ?? null);
        if ($coverageFrom instanceof \DateTimeInterface) {
            $coverageFrom = CarbonImmutable::instance($coverageFrom)->utc()->toDateTimeString();
        } else {
            try {
                $coverageFrom = CarbonImmutable::parse((string) $coverageFrom, 'UTC')->utc()->toDateTimeString();
            } catch (\Throwable) {
                $coverageFrom = (string) $coverageFrom;
            }
        }

        return implode('|', [
            $row instanceof CommercialCommissionRosterMember ? (string) $row->month : (string) ($row['month'] ?? ''),
            $row instanceof CommercialCommissionRosterMember ? (string) $row->delegation_key : (string) ($row['delegation_key'] ?? ''),
            $row instanceof CommercialCommissionRosterMember ? (string) $row->salesforce_user_id : (string) ($row['salesforce_user_id'] ?? ''),
            $coverageFrom,
            $row instanceof CommercialCommissionRosterMember ? (string) $row->source : (string) ($row['source'] ?? ''),
        ]);
    }

    /** @param array<string, mixed> $left @param array<string, mixed> $right */
    private function intervalsOverlap(array $left, array $right): bool
    {
        $leftFrom = $this->dateTime($left['coverage_from'] ?? null);
        $rightFrom = $this->dateTime($right['coverage_from'] ?? null);
        $leftTo = $this->dateTime($left['coverage_to'] ?? null, nullable: true);
        $rightTo = $this->dateTime($right['coverage_to'] ?? null, nullable: true);
        if ($leftFrom === null || $rightFrom === null) {
            return false;
        }

        $latestFrom = $leftFrom->greaterThan($rightFrom) ? $leftFrom : $rightFrom;
        $earliestTo = match (true) {
            $leftTo === null => $rightTo,
            $rightTo === null => $leftTo,
            $leftTo->lessThan($rightTo) => $leftTo,
            default => $rightTo,
        };

        return $earliestTo === null || $latestFrom->lessThan($earliestTo);
    }

    /** @param array<string, mixed> $result */
    private function addUnresolved(array &$result, string $reason): void
    {
        $result['unresolved'][$reason] = ($result['unresolved'][$reason] ?? 0) + 1;
    }

    /** @param array<string, mixed> $result @param array<string, mixed> $evaluation */
    private function addDiagnostic(array &$result, CarbonImmutable $month, string $userId, array $evaluation, string $reason): void
    {
        $result['diagnostics'][] = [
            'month' => $month->format('Y-m'),
            'salesforce_user_id' => $userId,
            'snapshot_id' => $evaluation['snapshot']->id ?? null,
            'store_key' => $evaluation['resolution']['store_key'] ?? null,
            'reason' => $reason,
            'observed_through' => $evaluation['historical_through']?->toIso8601String(),
            'historical_through_month_end' => $evaluation['historical_through_month_end'] ?? false,
        ];
    }

    /** @param array<string, mixed> $diagnostic */
    private function openDiagnostic(array $diagnostic): void
    {
        $this->alerts->open(
            'store_manager_roster_sync',
            'low',
            self::COMMAND_SOURCE,
            implode(':', [
                (string) ($diagnostic['month'] ?? 'unknown'),
                (string) ($diagnostic['salesforce_user_id'] ?? 'unknown'),
                (string) ($diagnostic['snapshot_id'] ?? 'none'),
                (string) ($diagnostic['reason'] ?? 'unknown'),
            ]),
            'La adscripción automática del roster no es verificable para toda la cobertura observada; queda pendiente.',
            [
                'month' => $diagnostic['month'] ?? null,
                'salesforce_user_id' => $diagnostic['salesforce_user_id'] ?? null,
                'snapshot_id' => $diagnostic['snapshot_id'] ?? null,
                'store_key' => $diagnostic['store_key'] ?? null,
                'reason' => $diagnostic['reason'] ?? null,
            ],
        );
    }

    private function monthStart(CarbonImmutable $date): CarbonImmutable
    {
        return CarbonImmutable::parse(
            $date->setTimezone(self::DATASET_TIMEZONE)->format('Y-m-01 00:00:00'),
            self::DATASET_TIMEZONE,
        );
    }

    private function dateTime(mixed $value, bool $nullable = false): ?CarbonImmutable
    {
        if ($value === null || ($nullable && trim((string) $value) === '')) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function snapshotDate(CommercialDelegationSnapshot $snapshot, string $column): ?CarbonImmutable
    {
        $value = $snapshot->getRawOriginal($column);
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value, 'UTC')->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
