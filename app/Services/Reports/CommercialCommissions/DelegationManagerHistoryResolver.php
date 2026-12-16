<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\SalesforceDelegationManagerHistory;
use App\Models\SalesforceUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DelegationManagerHistoryResolver
{
    private const TABLE = 'salesforce_delegation_manager_history';

    private const REQUIRED_COLUMNS = [
        'delegation_key',
        'delegation_name',
        'manager_salesforce_user_id',
        'manager_name',
        'effective_at',
        'coverage_from',
        'coverage_to',
        'history_verified',
    ];

    public function __construct(private readonly CommercialCommissionFormulaConfigService $formulaConfig) {}

    public function resolve(CarbonImmutable $month, array $delegationLabels): array
    {
        if ($month->lt(CarbonImmutable::parse('2026-07-01'))) {
            return [];
        }

        $keys = collect($delegationLabels)
            ->map(fn (string $label): string => $this->canonicalDelegationKey($label))
            ->filter()
            ->unique()
            ->values();
        $schemaIssue = $this->schemaIssue();
        if ($schemaIssue !== null) {
            Log::warning('Historico de jefes de tienda no disponible para resolver comisiones.', [
                'integration' => 'delegation_manager_history',
                'status' => $schemaIssue,
            ]);

            return $this->unverifiedResults($month, $delegationLabels, $keys);
        }

        $monthEnd = $month->addMonth();
        [$rows, $identityIssues] = $this->canonicalHistoryRows(
            $this->queryHistoryRows($keys, $month),
            $keys,
        );

        return $keys->mapWithKeys(function (string $key) use ($rows, $identityIssues, $month, $monthEnd): array {
            /** @var Collection<int, SalesforceDelegationManagerHistory> $timeline */
            $timeline = $rows->get($key, collect());
            $delegationIdentityIssues = array_values(array_unique($identityIssues[$key] ?? []));
            $effective = $timeline->filter(fn ($row): bool => $row->coverage_from->lt($monthEnd)
                && ($row->coverage_to === null || $row->coverage_to->gt($month)))->values();
            $closingInstant = $monthEnd->subSecond();
            $closing = $effective
                ->filter(fn ($row): bool => $row->history_verified
                    && filled($row->manager_salesforce_user_id)
                    && $row->coverage_from->lte($closingInstant)
                    && ($row->coverage_to === null || $row->coverage_to->gt($closingInstant)))
                ->sortByDesc('effective_at')
                ->first();
            $closingVerified = $closing !== null && $delegationIdentityIssues === [];
            // Only verified historical coverage can prove a rotation. A
            // monthly administrative/provisional closing confirmation selects
            // the operational manager, but it does not turn that confirmation
            // into a historical rotation event.
            $verifiedHistorical = $effective
                ->filter(fn ($row): bool => (bool) $row->history_verified)
                ->values();
            $rotationVerified = $delegationIdentityIssues === []
                && $this->coversWholePeriod($verifiedHistorical, $month, $monthEnd);
            $rotationEvidence = $effective
                ->filter(fn ($row): bool => $row->history_verified || ! in_array(
                    $this->evidenceType($row),
                    [
                        DelegationManagerEvidenceService::TYPE_MONTH_END,
                        DelegationManagerEvidenceService::TYPE_PROVISIONAL_MONTH_END,
                    ],
                    true,
                ));
            $distinct = $rotationEvidence->pluck('manager_salesforce_user_id')->filter()->unique()->count();
            $label = $closing?->delegation_name ?? $effective->last()?->delegation_name ?? $key;
            $newPlan = $month->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM));
            $alert = $delegationIdentityIssues !== []
                ? 'La identidad de la delegación del historial de responsables es contradictoria; la resolución queda pendiente.'
                : (($newPlan ? $distinct >= 2 : $distinct > 2)
                ? sprintf(
                    '%s ha tenido %d jefes de tienda demostrados durante %s. Revisar la asignación de la comisión.',
                    $label,
                    $distinct,
                    $month->locale('es')->translatedFormat('F \d\e Y'),
                )
                : null);

            return [$key => [
                'store_manager_salesforce_user_id' => $closingVerified ? $closing->manager_salesforce_user_id : null,
                'store_manager_name' => $closingVerified ? $closing->manager_name : null,
                'store_manager_history_status' => $closingVerified ? 'verified' : 'unverified',
                'store_manager_closing_status' => $closingVerified ? 'verified' : 'unverified',
                'store_manager_closing_evidence_type' => $closing !== null ? $this->evidenceType($closing) : null,
                // The selected closing manager owns the monthly economic
                // attribution. Rotation coverage remains auditable but is no
                // longer a blocker when the closing identity is evidenced.
                'store_manager_rotation_history_status' => $rotationVerified
                    ? 'verified'
                    : ($closingVerified ? 'partial' : 'unverified'),
                'store_manager_distinct_count' => $distinct,
                'store_manager_alert' => $alert,
                'store_manager_evidence_count' => $effective->count(),
                'store_manager_identity_status' => $delegationIdentityIssues === [] ? 'resolved' : 'conflict',
                'store_manager_identity_issues' => $delegationIdentityIssues,
            ]];
        })->all();
    }

    /**
     * Resolve the operational manager without weakening the certifiable
     * resolver above. The result may use a unique partial historical candidate
     * or the latest unambiguous current observation, but it never promotes
     * either one to history_verified.
     *
     * @return array<string, array<string, mixed>>
     */
    public function resolveOperational(CarbonImmutable $month, array $delegationLabels): array
    {
        $keys = collect($delegationLabels)
            ->map(fn (string $label): string => $this->canonicalDelegationKey($label))
            ->filter()
            ->unique()
            ->values();
        $strict = $this->resolve($month, $delegationLabels);

        if ($keys->isEmpty() || $this->schemaIssue() !== null) {
            return $keys->mapWithKeys(fn (string $key): array => [$key => [
                ...($strict[$key] ?? $this->unverifiedResult($key)),
                'store_manager_operational_status' => 'unresolved',
                'store_manager_operational_source' => null,
                'store_manager_operational_provisional' => true,
                'store_manager_operational_issues' => ['No existe evidencia local suficiente del responsable de cierre.'],
            ]])->all();
        }

        [$rows, $identityIssues] = $this->canonicalHistoryRows(
            $this->queryHistoryRows($keys),
            $keys,
        );
        $managerIds = $rows
            ->flatMap(fn (Collection $timeline): Collection => $timeline->pluck('manager_salesforce_user_id'))
            ->filter()
            ->unique()
            ->values();
        $names = Schema::hasTable('salesforce_users') && $managerIds->isNotEmpty()
            ? SalesforceUser::query()
                ->whereIn('salesforce_id', $managerIds->all())
                ->pluck('name', 'salesforce_id')
            : collect();

        return $keys->mapWithKeys(function (string $key) use ($rows, $identityIssues, $strict, $month, $names): array {
            $base = $strict[$key] ?? $this->unverifiedResult($key);
            $delegationIdentityIssues = array_values(array_unique($identityIssues[$key] ?? []));
            if ($delegationIdentityIssues !== []) {
                return [$key => [
                    ...$base,
                    'store_manager_operational_status' => 'unresolved',
                    'store_manager_operational_source' => null,
                    'store_manager_operational_provisional' => true,
                    'store_manager_operational_issues' => $delegationIdentityIssues,
                ]];
            }

            $timeline = $this->timelineAfterAutomaticRecovery($rows->get($key, collect()), $month);
            $monthEnd = $month->addMonth();
            $closingInstant = $monthEnd->subSecond();
            $inMonth = $timeline->filter(fn (SalesforceDelegationManagerHistory $row): bool => $row->coverage_from !== null
                && $row->coverage_from->lt($monthEnd)
                && ($row->coverage_to === null || $row->coverage_to->gt($month))
                && filled($row->manager_salesforce_user_id));
            $businessClosing = $inMonth
                ->filter(fn (SalesforceDelegationManagerHistory $row): bool => in_array($this->evidenceType($row), [
                    DelegationManagerEvidenceService::TYPE_MONTH_END,
                    DelegationManagerEvidenceService::TYPE_PROVISIONAL_MONTH_END,
                ], true)
                    && $row->coverage_from->lte($closingInstant)
                    && ($row->coverage_to === null || $row->coverage_to->gt($closingInstant)))
                ->sortByDesc('effective_at')
                ->values();
            $businessClosingIds = $businessClosing->pluck('manager_salesforce_user_id')->unique()->values();
            $strictManagerId = (string) ($base['store_manager_salesforce_user_id'] ?? '');

            if ($businessClosingIds->count() > 1) {
                return [$key => [
                    ...$base,
                    'store_manager_salesforce_user_id' => null,
                    'store_manager_name' => null,
                    'store_manager_history_status' => 'unverified',
                    'store_manager_closing_status' => 'ambiguous',
                    'store_manager_closing_evidence_type' => null,
                    'store_manager_operational_status' => 'ambiguous',
                    'store_manager_operational_source' => null,
                    'store_manager_operational_provisional' => true,
                    'store_manager_operational_issues' => ['Existen varias confirmaciones de cierre de negocio con responsables distintos para el mismo periodo.'],
                ]];
            }

            if ($businessClosingIds->count() === 1
                && ($strictManagerId === '' || $strictManagerId !== (string) $businessClosingIds->first())) {
                $candidate = $businessClosing->first();
                $evidenceType = $this->evidenceType($candidate);
                $isProvisional = $evidenceType === DelegationManagerEvidenceService::TYPE_PROVISIONAL_MONTH_END;

                return [$key => [
                    ...$base,
                    'store_manager_salesforce_user_id' => (string) $candidate->manager_salesforce_user_id,
                    'store_manager_name' => $candidate->manager_name ?: $names->get((string) $candidate->manager_salesforce_user_id),
                    // A closing confirmation selects the economic manager for
                    // the operational report, but it does not fabricate full
                    // monthly history or make the row certifiable.
                    'store_manager_history_status' => 'unverified',
                    'store_manager_closing_status' => $isProvisional ? 'provisional' : 'confirmed',
                    'store_manager_closing_evidence_type' => $evidenceType,
                    'store_manager_rotation_history_status' => 'unverified',
                    'store_manager_operational_status' => $isProvisional ? 'provisional_closing' : 'confirmed_closing',
                    'store_manager_operational_source' => $isProvisional
                        ? 'business_provisional_closing_confirmation'
                        : 'business_closing_confirmation',
                    'store_manager_operational_provisional' => true,
                    'store_manager_operational_issues' => [$isProvisional
                        ? 'La asignacion provisional de cierre no acredita retrospectivamente la cobertura completa del mes.'
                        : 'La confirmacion de cierre no acredita retrospectivamente la cobertura completa del mes.'],
                ]];
            }

            if (($base['store_manager_history_status'] ?? null) === 'verified'
                && filled($base['store_manager_salesforce_user_id'] ?? null)) {
                return [$key => [
                    ...$base,
                    'store_manager_operational_status' => 'verified_closing',
                    'store_manager_operational_source' => 'historical_closing_evidence',
                    'store_manager_operational_provisional' => false,
                    'store_manager_operational_issues' => [],
                ]];
            }

            $historicalInMonth = $inMonth->reject(
                fn (SalesforceDelegationManagerHistory $row): bool => in_array($row->source, ['daily_observation', 'current_observation'], true)
            );
            $inMonthIds = $historicalInMonth->pluck('manager_salesforce_user_id')->unique()->values();
            $candidate = null;
            $source = null;
            $status = 'unresolved';
            $issues = [];

            if ($inMonthIds->count() === 1) {
                $candidate = $historicalInMonth->sortByDesc('effective_at')->first();
                $source = 'partial_historical_evidence';
                $status = 'provisional_candidate';
                $issues[] = 'El responsable candidato tiene cobertura histórica mensual incompleta.';
            } else {
                $currentObservations = $timeline
                    ->filter(fn (SalesforceDelegationManagerHistory $row): bool => in_array($row->source, ['daily_observation', 'current_observation'], true)
                        && filled($row->manager_salesforce_user_id))
                    ->sortByDesc(fn (SalesforceDelegationManagerHistory $row): int => $row->observed_at?->getTimestamp()
                        ?? $row->effective_at?->getTimestamp()
                        ?? 0)
                    ->values();
                $latestObservedAt = $currentObservations->first()?->observed_at;
                $latest = $latestObservedAt === null
                    ? $currentObservations->take(1)
                    : $currentObservations->filter(fn (SalesforceDelegationManagerHistory $row): bool => $row->observed_at?->equalTo($latestObservedAt));
                $latestIds = $latest->pluck('manager_salesforce_user_id')->unique()->values();
                if ($latestIds->count() === 1) {
                    $candidate = $latest->first();
                    $source = 'latest_current_observation';
                    $status = 'provisional_current';
                    $issues[] = 'El responsable procede de la última observación local y no acredita retrospectivamente todo el mes.';
                } elseif ($inMonthIds->count() > 1 || $latestIds->count() > 1) {
                    $status = 'ambiguous';
                    $issues[] = 'Existen varios responsables candidatos sin una identidad inequívoca al cierre.';
                } else {
                    $issues[] = 'No existe evidencia local suficiente del responsable de cierre.';
                }
            }

            if ($candidate !== null) {
                $managerId = (string) $candidate->manager_salesforce_user_id;
                $managerName = $candidate->manager_name ?: $names->get($managerId);

                return [$key => [
                    ...$base,
                    'store_manager_salesforce_user_id' => $managerId,
                    'store_manager_name' => $managerName,
                    'store_manager_operational_status' => $status,
                    'store_manager_operational_source' => $source,
                    'store_manager_operational_provisional' => true,
                    'store_manager_operational_issues' => array_values(array_unique($issues)),
                ]];
            }

            return [$key => [
                ...$base,
                'store_manager_operational_status' => $status,
                'store_manager_operational_source' => null,
                'store_manager_operational_provisional' => true,
                'store_manager_operational_issues' => array_values(array_unique($issues)),
            ]];
        })->all();
    }

    /**
     * Returns every verified manager covering any part of the month. This is
     * deliberately independent from opportunity owners: a manager with no
     * operation in the period must still receive the correct exemption.
     */
    public function verifiedManagerIds(CarbonImmutable $month): array
    {
        if ($month->lt(CarbonImmutable::parse('2026-10-01')) || $this->schemaIssue() !== null) {
            return [];
        }

        return SalesforceDelegationManagerHistory::query()
            ->where('history_verified', true)
            ->whereNotNull('manager_salesforce_user_id')
            ->where('coverage_from', '<', $month->addMonth())
            ->where(fn ($query) => $query->whereNull('coverage_to')->orWhere('coverage_to', '>', $month))
            ->distinct()
            ->pluck('manager_salesforce_user_id')
            ->filter()
            ->map(fn (mixed $id): string => (string) $id)
            ->values()
            ->all();
    }

    private function schemaIssue(): ?string
    {
        if (! Schema::hasTable(self::TABLE)) {
            return 'table_missing';
        }

        $columns = array_map('strtolower', Schema::getColumnListing(self::TABLE));

        return array_diff(self::REQUIRED_COLUMNS, $columns) === [] ? null : 'schema_upgrade_pending';
    }

    private function canonicalDelegationKey(string $label): string
    {
        return $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $label)
            ?? $this->formulaConfig->delegationKey($label);
    }

    /**
     * Read all accredited aliases and IDs in one query, then group them by the
     * canonical identity without modifying any stored evidence row.
     *
     * @return array{0: Collection<string, Collection<int, SalesforceDelegationManagerHistory>>, 1: array<string, array<int, string>>}
     */
    private function canonicalHistoryRows(Collection $rows, Collection $requestedKeys): array
    {
        $requested = array_fill_keys($requestedKeys->all(), true);
        $grouped = collect();
        $issues = [];

        foreach ($rows as $row) {
            $identity = $this->formulaConfig->storeManagerDelegationIdentity(
                $row->delegation_salesforce_id,
                $row->delegation_name,
            );
            $canonicalKey = ($identity['status'] ?? null) === 'matched'
                ? (string) ($identity['canonical_key'] ?? '')
                : $this->formulaConfig->canonicalStoreManagerDelegationKey(
                    null,
                    null,
                    (string) ($row->delegation_key ?? ''),
                );

            if (($identity['status'] ?? null) === 'contradiction') {
                $canonicalKey = filled($identity['id_store_key'] ?? null)
                    ? (string) $identity['id_store_key']
                    : $this->formulaConfig->canonicalStoreManagerDelegationKey(
                        null,
                        null,
                        (string) ($row->delegation_key ?? ''),
                    );
                if ($canonicalKey !== null && $canonicalKey !== '' && isset($requested[$canonicalKey])) {
                    $issues[$canonicalKey][] = (string) ($identity['reason'] ?? 'La identidad de la delegación es contradictoria.');
                } else {
                    $issues['*'][] = (string) ($identity['reason'] ?? 'La identidad de la delegación es contradictoria.');
                }

                continue;
            }

            if (($identity['status'] ?? null) !== 'matched'
                || $canonicalKey === null
                || $canonicalKey === ''
                || ! isset($requested[$canonicalKey])) {
                if (($identity['status'] ?? null) === 'ambiguous') {
                    $issues['*'][] = (string) ($identity['reason'] ?? 'La identidad de la delegación es ambigua.');
                }

                continue;
            }

            $grouped[$canonicalKey] = ($grouped->get($canonicalKey, collect()))->push($row);
        }

        $wildcardIssues = array_values(array_unique($issues['*'] ?? []));
        foreach ($requestedKeys as $key) {
            if ($wildcardIssues !== []) {
                $issues[$key] = array_values(array_unique([
                    ...($issues[$key] ?? []),
                    ...$wildcardIssues,
                ]));
            }
        }

        return [$grouped, $issues];
    }

    private function queryHistoryRows(Collection $keys, ?CarbonImmutable $month = null): Collection
    {
        $lookupKeys = [];
        $lookupIds = [];
        foreach ($keys as $key) {
            $lookup = $this->formulaConfig->storeManagerDelegationLookup((string) $key);
            $lookupKeys = [...$lookupKeys, ...$lookup['keys']];
            $lookupIds = [...$lookupIds, ...$lookup['salesforce_ids']];
        }

        $query = SalesforceDelegationManagerHistory::query()
            ->where(function ($builder) use ($lookupKeys, $lookupIds): void {
                if ($lookupKeys !== []) {
                    $builder->whereIn('delegation_key', array_values(array_unique($lookupKeys)));
                }
                if ($lookupIds !== []) {
                    $builder->orWhereIn('delegation_salesforce_id', array_values(array_unique($lookupIds)));
                }
            })
            ->orderByDesc('observed_at')
            ->orderByDesc('effective_at');

        if ($month !== null) {
            $monthEnd = $month->addMonth();
            $query
                ->where('coverage_from', '<', $monthEnd)
                ->where(fn ($builder) => $builder->whereNull('coverage_to')->orWhere('coverage_to', '>', $month));
        }

        return $query->get();
    }

    private function unverifiedResults(CarbonImmutable $month, array $delegationLabels, Collection $keys): array
    {
        $labelsByKey = collect($delegationLabels)->mapWithKeys(
            fn (string $label): array => [$this->canonicalDelegationKey($label) => $label]
        );

        return $keys->mapWithKeys(function (string $key) use ($labelsByKey): array {
            $label = $labelsByKey->get($key, $key);

            return [$key => [
                'store_manager_salesforce_user_id' => null,
                'store_manager_name' => null,
                'store_manager_history_status' => 'unverified',
                'store_manager_closing_status' => 'unverified',
                'store_manager_closing_evidence_type' => null,
                'store_manager_rotation_history_status' => 'unverified',
                'store_manager_distinct_count' => null,
                'store_manager_alert' => null,
                'store_manager_evidence_count' => 0,
                'store_manager_identity_status' => 'unresolved',
                'store_manager_identity_issues' => [],
            ]];
        })->all();
    }

    /** @return array<string, mixed> */
    private function unverifiedResult(string $key): array
    {
        return [
            'store_manager_salesforce_user_id' => null,
            'store_manager_name' => null,
            'store_manager_history_status' => 'unverified',
            'store_manager_closing_status' => 'unverified',
            'store_manager_closing_evidence_type' => null,
            'store_manager_rotation_history_status' => 'unverified',
            'store_manager_distinct_count' => 0,
            'store_manager_alert' => null,
            'store_manager_evidence_count' => 0,
            'store_manager_identity_status' => 'unresolved',
            'store_manager_identity_issues' => [],
        ];
    }

    private function coversWholePeriod(Collection $rows, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $cursor = $start;

        while ($cursor->lt($end)) {
            $covering = $rows->filter(fn ($row): bool => $row->history_verified
                && filled($row->manager_salesforce_user_id)
                && $row->coverage_from->lte($cursor)
                && ($row->coverage_to === null || $row->coverage_to->gt($cursor)))
                ->sortByDesc(fn ($row): int => $row->coverage_to?->getTimestamp() ?? PHP_INT_MAX)
                ->first();
            if ($covering === null) {
                return false;
            }

            $next = $covering->coverage_to ?? $end;
            if ($next->lte($cursor)) {
                return false;
            }
            $cursor = $next->min($end);
        }

        return true;
    }

    private function evidenceType(SalesforceDelegationManagerHistory $row): ?string
    {
        $sourceKey = (string) $row->source_key;

        return match (true) {
            str_starts_with($sourceKey, 'confirmed-full:') => DelegationManagerEvidenceService::TYPE_FULL_MONTH,
            str_starts_with($sourceKey, 'confirmed-close:') => DelegationManagerEvidenceService::TYPE_MONTH_END,
            str_starts_with($sourceKey, 'provisional-close:') => DelegationManagerEvidenceService::TYPE_PROVISIONAL_MONTH_END,
            default => null,
        };
    }

    /**
     * A recovery marker deactivates only the unverified monthly closing rows
     * that preceded it. Verified historical coverage remains authoritative and
     * all original rows stay available to the audit projection.
     *
     * @param  Collection<int, SalesforceDelegationManagerHistory>  $timeline
     * @return Collection<int, SalesforceDelegationManagerHistory>
     */
    private function timelineAfterAutomaticRecovery(Collection $timeline, CarbonImmutable $month): Collection
    {
        $monthEnd = $month->addMonth();
        $marker = $timeline
            ->filter(fn (SalesforceDelegationManagerHistory $row): bool => $this->isAutomaticRecovery($row)
                && $row->coverage_from !== null
                && $row->coverage_from->lt($monthEnd)
                && ($row->coverage_to === null || $row->coverage_to->gt($month)))
            ->sortByDesc(fn (SalesforceDelegationManagerHistory $row): int => $row->observed_at?->getTimestamp()
                ?? $row->effective_at?->getTimestamp()
                ?? 0)
            ->first();

        if ($marker === null) {
            return $timeline;
        }

        return $timeline->reject(function (SalesforceDelegationManagerHistory $row) use ($marker): bool {
            if ($row->history_verified || ! $this->isMonthlyClosingConfirmation($row)) {
                return false;
            }

            $effectiveBeforeMarker = $row->effective_at?->lt($marker->effective_at);
            $sameEffectiveTime = $row->effective_at?->equalTo($marker->effective_at);
            $observedBeforeMarker = $row->observed_at?->lessThanOrEqualTo($marker->observed_at);

            return $effectiveBeforeMarker || ($sameEffectiveTime && $observedBeforeMarker);
        })->values();
    }

    private function isAutomaticRecovery(SalesforceDelegationManagerHistory $row): bool
    {
        return str_starts_with((string) $row->source_key, 'automatic-recovery:');
    }

    private function isMonthlyClosingConfirmation(SalesforceDelegationManagerHistory $row): bool
    {
        return in_array($this->evidenceType($row), [
            DelegationManagerEvidenceService::TYPE_MONTH_END,
            DelegationManagerEvidenceService::TYPE_PROVISIONAL_MONTH_END,
        ], true);
    }
}
