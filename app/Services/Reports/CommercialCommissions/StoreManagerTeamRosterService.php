<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\CommercialCommissionRosterMember;
use App\Models\SalesforceUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StoreManagerTeamRosterService
{
    private const TABLE = 'store_manager_commission_roster_members';

    private const CURRENT_ASSIGNMENT_TEMPORAL_EFFECTIVE_FROM = '2026-11-01';

    private const COMMERCIAL_PROFILES = [
        'Compra/Venta',
        'Comerciales Partner Community',
    ];

    public function __construct(private readonly CommercialCommissionFormulaConfigService $formulaConfig) {}

    /**
     * Resolve the evidence-backed team roster for a month in one query.
     * Operation owners are intentionally not used as a substitute for this
     * evidence; the dashboard can show them as provisional components only.
     *
     * @param  array<int, string>  $delegationLabels
     * @return array<string, array{status: string, members: array<string, array<string, mixed>>, observed_members: array<string, array<string, mixed>>, verified_member_count: int, observed_member_count: int, evidence_count: int, issues: array<int, string>}>
     */
    public function resolve(CarbonImmutable $month, array $delegationLabels): array
    {
        $keys = collect($delegationLabels)
            ->filter()
            ->map(fn (string $label): string => $this->canonicalDelegationKey($label))
            ->unique()
            ->values();

        if ($keys->isEmpty()) {
            return [];
        }

        if (! Schema::hasTable(self::TABLE)) {
            return $keys->mapWithKeys(fn (string $key): array => [$key => $this->pendingResult('Falta el esquema de adscripción histórica del equipo.')])->all();
        }

        $periodStart = $month->startOfMonth();
        $monthEnd = $periodStart->addMonth();
        $evidenceRows = CommercialCommissionRosterMember::query()
            ->where('month', $periodStart->format('Y-m'))
            ->where('coverage_from', '<', $monthEnd)
            ->where(fn ($query) => $query->whereNull('coverage_to')->orWhere('coverage_to', '>', $periodStart))
            ->orderBy('coverage_from')
            ->get();
        $evidenceRows = $evidenceRows->map(function (CommercialCommissionRosterMember $row): CommercialCommissionRosterMember {
            $row->setAttribute('__canonical_delegation_key', $this->canonicalRosterKey($row));

            return $row;
        });
        $rows = $evidenceRows->groupBy(fn (CommercialCommissionRosterMember $row): string => (string) $row->getAttribute('__canonical_delegation_key'));

        $conflictsByDelegation = [];
        $conflictingUserIdsByDelegation = [];
        $evidenceRows->groupBy('salesforce_user_id')->each(function ($userRows, string $userId) use (&$conflictsByDelegation, &$conflictingUserIdsByDelegation): void {
            $userRows = $userRows->values();

            foreach ($userRows as $index => $left) {
                foreach ($userRows->slice($index + 1) as $right) {
                    // A Salesforce observation and a manual confirmation for
                    // the same physical delegation corroborate one another.
                    // Only overlapping assignments to different delegations
                    // are a roster conflict.
                    if ($this->canonicalRosterKey($left) === $this->canonicalRosterKey($right)) {
                        continue;
                    }
                    if (! $this->intervalsOverlap($left, $right)) {
                        continue;
                    }

                    $message = 'El usuario Salesforce '.$userId.' tiene adscripciones solapadas entre '
                        .$left->delegation_name.' y '.$right->delegation_name.'.';
                    $leftKey = $this->canonicalRosterKey($left);
                    $rightKey = $this->canonicalRosterKey($right);
                    $conflictsByDelegation[$leftKey][] = $message;
                    $conflictsByDelegation[$rightKey][] = $message;
                    $conflictingUserIdsByDelegation[$leftKey][] = $userId;
                    $conflictingUserIdsByDelegation[$rightKey][] = $userId;
                }
            }
        });

        $identityIssuesByUser = [];
        $identitiesByUser = Schema::hasTable('salesforce_users')
            ? SalesforceUser::query()
                ->whereIn('salesforce_id', $evidenceRows->pluck('salesforce_user_id')->filter()->unique()->values()->all())
                ->get(['salesforce_id', 'name'])
                ->groupBy('salesforce_id')
            : collect();
        $evidenceRows->groupBy('salesforce_user_id')->each(function ($userRows, string $userId) use ($identitiesByUser, &$identityIssuesByUser): void {
            $identities = $identitiesByUser->get($userId, collect())->values();
            $issues = [];
            if ($identities->isEmpty()) {
                $issues[] = 'El usuario Salesforce '.$userId.' no tiene una identidad local verificable.';
            } elseif ($identities->count() > 1) {
                $issues[] = 'El usuario Salesforce '.$userId.' tiene varias identidades locales y es ambiguo.';
            } elseif (blank($identities->first()->name)) {
                $issues[] = 'El usuario Salesforce '.$userId.' no tiene un nombre local verificable.';
            } else {
                $localName = $this->normalizeName((string) $identities->first()->name);
                if ($userRows->contains(fn (CommercialCommissionRosterMember $row): bool => $this->normalizeName((string) $row->member_name) !== $localName)) {
                    $issues[] = 'El nombre del roster no coincide con la identidad local del usuario Salesforce '.$userId.'.';
                }
            }
            if ($issues !== []) {
                $identityIssuesByUser[$userId] = $issues;
            }
        });
        $temporalTransferUserIds = [];
        $evidenceRows->groupBy('salesforce_user_id')->each(function ($userRows, string $userId) use ($periodStart, $monthEnd, $conflictingUserIdsByDelegation, $identityIssuesByUser, &$temporalTransferUserIds): void {
            $delegationCount = $userRows->pluck('delegation_key')->filter()->unique()->count();
            if ($delegationCount < 2
                || isset($identityIssuesByUser[$userId])
                || collect($conflictingUserIdsByDelegation)->flatten()->contains($userId)
                || $userRows->contains(fn (CommercialCommissionRosterMember $row): bool => ! $row->history_verified)) {
                return;
            }

            if ($this->verifiedCoverageCoversPeriod($userRows, $periodStart, $monthEnd)) {
                $temporalTransferUserIds[$userId] = true;
            }
        });

        return $keys->mapWithKeys(function (string $key) use ($rows, $conflictsByDelegation, $conflictingUserIdsByDelegation, $identityIssuesByUser, $temporalTransferUserIds, $periodStart, $monthEnd): array {
            $evidence = $rows->get($key, collect());
            $issues = [
                ...($conflictsByDelegation[$key] ?? []),
                ...$evidence->flatMap(fn (CommercialCommissionRosterMember $row): array => $identityIssuesByUser[(string) $row->salesforce_user_id] ?? [])->all(),
            ];
            if ($evidence->isEmpty()) {
                return [$key => $this->pendingResult('Adscripción histórica del equipo no verificada para el periodo.')];
            }

            if ($evidence->contains(fn (CommercialCommissionRosterMember $row): bool => ! $row->history_verified)) {
                $issues[] = 'La adscripción del equipo contiene evidencia no verificada; cada intervalo debe quedar acreditado.';
            }
            if ($evidence->contains(fn (CommercialCommissionRosterMember $row): bool => blank($row->source) || blank($row->evidence_reference))) {
                $issues[] = 'La adscripción del equipo carece de procedencia o referencia auditable.';
            }

            $conflictingUserIds = array_values(array_unique(array_map(
                'strval',
                $conflictingUserIdsByDelegation[$key] ?? [],
            )));
            $observedMembers = $evidence
                ->filter(fn (CommercialCommissionRosterMember $row): bool => filled($row->salesforce_user_id))
                ->groupBy(fn (CommercialCommissionRosterMember $row): string => (string) $row->salesforce_user_id)
                ->mapWithKeys(function ($memberRows, string $userId) use ($conflictingUserIds, $identityIssuesByUser, $temporalTransferUserIds, $periodStart, $monthEnd): array {
                    /** @var Collection<int, CommercialCommissionRosterMember> $memberRows */
                    $first = $memberRows->sortBy('coverage_from')->first();
                    $identityIssues = $identityIssuesByUser[$userId] ?? [];
                    $hasConflict = in_array($userId, $conflictingUserIds, true);
                    $hasVerified = $memberRows->contains(fn (CommercialCommissionRosterMember $row): bool => $row->history_verified);
                    $hasUnverified = $memberRows->contains(fn (CommercialCommissionRosterMember $row): bool => ! $row->history_verified);
                    $isTemporalTransfer = ($temporalTransferUserIds[$userId] ?? false) === true;
                    $verifiedCoverageComplete = $this->verifiedCoverageCoversPeriod($memberRows, $periodStart, $monthEnd)
                        || ($isTemporalTransfer && ! $hasUnverified);
                    $coverageIssues = $verifiedCoverageComplete
                        ? []
                        : ['El usuario Salesforce '.$userId.' no tiene cobertura histórica verificada continua para el periodo.'];
                    $verificationStatus = $identityIssues !== []
                        ? 'invalid_identity'
                    : ($hasConflict ? 'conflict' : ($verifiedCoverageComplete && ! $hasUnverified ? 'verified' : ($hasVerified || $hasUnverified ? 'provisional' : 'unverified')));

                    return [$userId => [
                        'salesforce_user_id' => $userId,
                        'member_name' => $first?->member_name,
                        'verification_status' => $verificationStatus,
                        'is_verified' => $verificationStatus === 'verified',
                        'identity_verified' => $identityIssues === [],
                        'coverage_conflict' => $hasConflict,
                        'coverage_verified' => $verifiedCoverageComplete,
                        'temporal_transfer' => $isTemporalTransfer,
                        'coverage_scope' => $isTemporalTransfer ? 'period_via_temporal_transfer' : 'delegation_interval',
                        'issues' => [...$identityIssues, ...$coverageIssues],
                        'coverage_issues' => $coverageIssues,
                        'sources' => $memberRows->pluck('source')->filter()->unique()->values()->all(),
                        'coverage_intervals' => $memberRows->map(fn (CommercialCommissionRosterMember $row): array => [
                            'from' => $row->coverage_from?->toIso8601String(),
                            'to' => $row->coverage_to?->toIso8601String(),
                            'source' => $row->source,
                            'history_verified' => (bool) $row->history_verified,
                        ])->values()->all(),
                    ]];
                });

            $issues = [
                ...$issues,
                ...$observedMembers->flatMap(fn (array $member): array => $member['coverage_issues'] ?? [])->all(),
            ];

            $members = $observedMembers
                ->filter(function (array $member): bool {
                    return ($member['identity_verified'] ?? false) === true
                        && ($member['verification_status'] ?? null) === 'verified'
                        && ($member['coverage_verified'] ?? false) === true
                        && ($member['coverage_conflict'] ?? false) === false;
                })
                ->all();

            if ($members === []) {
                $issues[] = 'La adscripción histórica no contiene miembros verificables.';
            }

            return [$key => [
                'status' => $issues === [] ? 'verified' : 'pending',
                'members' => $members,
                'observed_members' => $observedMembers->all(),
                'verified_member_count' => count($members),
                'observed_member_count' => $observedMembers->count(),
                'evidence_count' => $evidence->count(),
                'issues' => array_values(array_unique($issues)),
            ]];
        })->all();
    }

    /**
     * Resolve the economic roster independently from the certifiable roster.
     * Verified and partial observations are usable for an operational result;
     * a current Salesforce assignment is the final explicit hypothesis when
     * no historical evidence exists for that user. It never mutates evidence
     * or changes history_verified.
     *
     * @param  Collection<int, SalesforceUser>  $currentUsers
     * @return array<string, array<string, mixed>>
     */
    public function resolveOperational(
        CarbonImmutable $month,
        array $delegationLabels,
        ?Collection $currentUsers = null,
    ): array {
        $strict = $this->resolve($month, $delegationLabels);
        $currentUsers ??= collect();
        $keys = collect($delegationLabels)
            ->filter()
            ->map(fn (string $label): string => $this->canonicalDelegationKey($label))
            ->unique()
            ->values();
        $observedDelegationKeysByUser = [];
        foreach ($strict as $delegationKey => $result) {
            foreach (array_keys($result['observed_members'] ?? []) as $userId) {
                $userId = (string) $userId;
                if ($userId === '') {
                    continue;
                }

                $observedDelegationKeysByUser[$userId] ??= [];
                $observedDelegationKeysByUser[$userId][] = (string) $delegationKey;
            }
        }
        foreach ($observedDelegationKeysByUser as $userId => $delegationKeys) {
            $observedDelegationKeysByUser[$userId] = array_values(array_unique($delegationKeys));
        }
        $conflictingUserIds = collect($strict)
            ->flatMap(fn (array $result): array => collect($result['observed_members'] ?? [])
                ->filter(fn (array $member): bool => in_array($member['verification_status'] ?? null, ['conflict', 'invalid_identity'], true))
                ->keys()
                ->all())
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values();

        return $keys->mapWithKeys(function (string $key) use ($strict, $currentUsers, $observedDelegationKeysByUser, $conflictingUserIds, $month): array {
            $base = $strict[$key] ?? $this->pendingResult('Adscripción histórica del equipo no verificada para el periodo.');
            $operationalMembers = collect();
            $excludedCurrentMembers = [];
            $operationalIssues = [];

            $recordTemporalExclusion = function (string $userId, SalesforceUser $user, bool $hasHistoricalEvidence) use (&$excludedCurrentMembers, &$operationalIssues, $month): bool {
                $createdDate = $this->approvedCreatedDate($user);
                if ($createdDate === null
                    || ! $month->greaterThanOrEqualTo(CarbonImmutable::parse(self::CURRENT_ASSIGNMENT_TEMPORAL_EFFECTIVE_FROM))
                    || ! $createdDate->startOfDay()->greaterThan($month->endOfMonth()->startOfDay())) {
                    return false;
                }

                $excludedCurrentMembers[$userId] = [
                    'salesforce_user_id' => $userId,
                    'created_date' => $createdDate->toIso8601String(),
                    'source' => 'salesforce.User.CreatedDate',
                    'period_end' => $month->endOfMonth()->toDateString(),
                    'reason' => $hasHistoricalEvidence
                        ? 'created_after_period_with_historical_evidence'
                        : 'created_after_period_without_period_evidence',
                    'historical_evidence_present' => $hasHistoricalEvidence,
                ];
                if ($hasHistoricalEvidence) {
                    $operationalIssues[] = 'El usuario Salesforce '.$userId.' tiene evidencia del periodo anterior a su CreatedDate aprobado; se excluye del roster operativo y queda pendiente de revisión.';
                }

                return true;
            };

            foreach ($base['members'] ?? [] as $userId => $member) {
                if (! $this->operationalAssignmentAllowedByEconomicException((string) $userId, $key, $month)) {
                    continue;
                }
                if (($member['coverage_conflict'] ?? false) === true
                    || in_array($member['verification_status'] ?? null, ['conflict', 'invalid_identity'], true)) {
                    continue;
                }
                $user = $currentUsers->get((string) $userId);
                if ($user instanceof SalesforceUser
                    && $recordTemporalExclusion((string) $userId, $user, true)) {
                    continue;
                }
                $operationalMembers->put((string) $userId, [
                    ...$member,
                    'operational_status' => 'verified',
                    'operational_source' => 'verified_roster',
                    'operational_provisional' => false,
                    'is_operational_member' => true,
                ]);
            }

            foreach ($base['observed_members'] ?? [] as $userId => $member) {
                $userId = (string) $userId;
                if (! $this->operationalAssignmentAllowedByEconomicException($userId, $key, $month)) {
                    continue;
                }
                if ($operationalMembers->has($userId)
                    || ($member['identity_verified'] ?? false) !== true
                    || ($member['coverage_conflict'] ?? false) === true) {
                    continue;
                }

                $user = $currentUsers->get($userId);
                if ($user instanceof SalesforceUser
                    && $recordTemporalExclusion($userId, $user, true)) {
                    continue;
                }

                $observedDelegations = $observedDelegationKeysByUser[$userId] ?? [];
                $currentDelegation = $user instanceof SalesforceUser
                    ? $this->validCurrentDelegationKey($user->user_delegation)
                    : null;
                $compatibleCurrentAssignment = $currentDelegation === $key
                    && $observedDelegations === [$key]
                    && ! $conflictingUserIds->contains($userId);

                $operationalMembers->put($userId, [
                    ...$member,
                    'operational_status' => 'provisional_observation',
                    'operational_source' => 'salesforce_observation',
                    'operational_provisional' => true,
                    'is_operational_member' => true,
                    ...($compatibleCurrentAssignment ? [
                        'operational_status' => 'provisional_compatible_assignment',
                        'operational_source' => 'current_salesforce_assignment_compatible_historical_gap',
                        'operational_coverage_fallback' => true,
                        'operational_fallback_reason' => 'current_assignment_compatible_with_partial_period_evidence',
                        'sources' => array_values(array_unique([
                            ...($member['sources'] ?? []),
                            'current_salesforce_assignment',
                        ])),
                    ] : []),
                ]);
            }

            $currentCandidates = $currentUsers
                ->filter(fn (SalesforceUser $user): bool => $this->validCurrentDelegationKey($user->user_delegation) === $key)
                ->filter(fn (SalesforceUser $user): bool => $user->is_active === true)
                ->filter(fn (SalesforceUser $user): bool => $user->commission_appraiser === true
                    || in_array((string) $user->profile_name, self::COMMERCIAL_PROFILES, true));

            foreach ($currentCandidates as $user) {
                $userId = (string) $user->salesforce_id;
                $observedDelegations = $observedDelegationKeysByUser[$userId] ?? [];
                if ($recordTemporalExclusion($userId, $user, $observedDelegations !== [])) {
                    continue;
                }
                // An authorized economic attribution is injected below at its
                // destination. It must not be reintroduced as a provisional
                // current assignment at the observed historical delegation.
                if ($this->formulaConfig->commercialEconomicExceptionFor($userId, $month) !== null) {
                    continue;
                }
                if ($operationalMembers->has($userId)
                    || $conflictingUserIds->contains($userId)
                    || ($observedDelegations !== [] && $observedDelegations !== [$key])) {
                    continue;
                }

                $operationalMembers->put($userId, [
                    'salesforce_user_id' => $userId,
                    'member_name' => $user->name,
                    'verification_status' => 'provisional',
                    'is_verified' => false,
                    'identity_verified' => true,
                    'coverage_conflict' => false,
                    'sources' => ['current_salesforce_assignment'],
                    'coverage_intervals' => [],
                    'operational_status' => 'provisional_current_assignment',
                    'operational_source' => 'current_salesforce_assignment',
                    'operational_provisional' => true,
                    'operational_observed_at' => now()->toIso8601String(),
                    'is_operational_member' => true,
                ]);
            }

            // This member is an explicit monthly economic decision, not new
            // historical roster evidence. It is usable by the economic
            // calculation only in the configured destination delegation.
            foreach ($currentUsers as $user) {
                $userId = (string) $user->salesforce_id;
                $exception = $this->formulaConfig->commercialEconomicExceptionFor($userId, $month);
                if (($exception['type'] ?? null) !== 'economic_attribution'
                    || $this->formulaConfig->canonicalEconomicDelegationKey($exception['delegation_key'] ?? null) !== $key) {
                    continue;
                }
                if ($recordTemporalExclusion($userId, $user, ($observedDelegationKeysByUser[$userId] ?? []) !== [])) {
                    continue;
                }

                $existingMember = $operationalMembers->get($userId, []);
                $operationalMembers->put($userId, [
                    ...$existingMember,
                    'salesforce_user_id' => $userId,
                    'member_name' => $user->name,
                    'verification_status' => 'authorized_exception',
                    'is_verified' => false,
                    'identity_verified' => true,
                    'coverage_conflict' => false,
                    'coverage_verified' => false,
                    'temporal_transfer' => false,
                    'coverage_scope' => 'economic_exception',
                    'coverage_intervals' => [],
                    'operational_status' => 'authorized_economic_exception',
                    'operational_source' => 'commercial_economic_exception',
                    'operational_provisional' => false,
                    'operational_exception' => true,
                    'economic_exception' => $exception,
                    'sources' => array_values(array_unique([
                        ...($existingMember['sources'] ?? []),
                        'commercial_economic_exception',
                    ])),
                    'is_operational_member' => true,
                ]);
            }

            $operationalMembers = $this->consolidateEconomicMembers($operationalMembers, $month);
            $provisionalCount = $operationalMembers->filter(
                fn (array $member): bool => ($member['operational_provisional'] ?? true) === true
            )->count();

            return [$key => [
                ...$base,
                'operational_members' => $operationalMembers->all(),
                'operational_member_count' => $operationalMembers->count(),
                'operational_verified_member_count' => $operationalMembers->filter(
                    fn (array $member): bool => ($member['operational_provisional'] ?? true) === false
                )->count(),
                'operational_provisional_member_count' => $provisionalCount,
                'operational_current_assignment_count' => $operationalMembers->filter(
                    fn (array $member): bool => ($member['operational_source'] ?? null) === 'current_salesforce_assignment'
                )->count(),
                'operational_compatible_assignment_count' => $operationalMembers->filter(
                    fn (array $member): bool => ($member['operational_source'] ?? null) === 'current_salesforce_assignment_compatible_historical_gap'
                )->count(),
                'excluded_current_members' => array_values($excludedCurrentMembers),
                'created_date_exclusion_count' => count($excludedCurrentMembers),
                'operational_status' => $operationalMembers->isEmpty()
                    ? 'pending'
                    : ($provisionalCount > 0 ? 'provisional' : 'verified'),
                'operational_issues' => array_values(array_unique([
                    ...($provisionalCount > 0
                        ? ['La composición operativa incluye adscripciones provisionales; no es evidencia certificable.']
                        : []),
                    ...$operationalIssues,
                ])),
            ]];
        })->all();
    }

    private function validCurrentDelegationKey(mixed $value): ?string
    {
        $label = trim((string) $value);
        if ($label === '') {
            return null;
        }

        $normalized = Str::of($label)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->trim()
            ->value();
        foreach (['unknown', 'desconoc', 'ambig', 'sin deleg', 'sin asign', 'no informado', 'no disponible', 'n a', 'null'] as $marker) {
            if (str_contains($normalized, $marker)) {
                return null;
            }
        }

        $key = $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $label);

        return $key !== null
            && $key !== ''
            && $this->formulaConfig->shouldIncludeDelegationLabel($label)
            ? $key
            : null;
    }

    private function canonicalDelegationKey(string $label): string
    {
        return $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $label)
            ?? $this->formulaConfig->delegationKey($label);
    }

    private function canonicalRosterKey(CommercialCommissionRosterMember $row): string
    {
        $canonical = $this->formulaConfig->canonicalStoreManagerDelegationKey(
            null,
            (string) ($row->delegation_name ?? ''),
            (string) ($row->delegation_key ?? ''),
        );

        return $canonical ?? (string) $row->delegation_key;
    }

    private function operationalAssignmentAllowedByEconomicException(
        string $userId,
        string $delegationKey,
        CarbonImmutable $month,
    ): bool {
        $exception = $this->formulaConfig->commercialEconomicExceptionFor($userId, $month);

        if ($exception === null) {
            return true;
        }

        return match ($exception['type'] ?? null) {
            'eligibility_exclusion' => false,
            'economic_attribution' => $this->formulaConfig->canonicalEconomicDelegationKey($exception['delegation_key'] ?? null) === $delegationKey,
            default => true,
        };
    }

    /**
     * Collapse only explicitly authorised account equivalences in the
     * economic roster. Raw evidence and the strict roster remain untouched;
     * the representative carries the contributing Salesforce IDs for audit.
     *
     * @param  Collection<string, array<string, mixed>>  $members
     * @return Collection<string, array<string, mixed>>
     */
    private function consolidateEconomicMembers(Collection $members, CarbonImmutable $month): Collection
    {
        $consolidated = collect();

        foreach ($members as $userId => $member) {
            $userId = (string) $userId;
            $identity = $this->formulaConfig->commercialEconomicIdentityFor($userId, $month);
            $representativeId = (string) ($identity['representative_user_id'] ?? $userId);
            $accountIds = array_values(array_unique([
                ...($identity['account_ids'] ?? [$userId]),
                ...($member['economic_identity_account_ids'] ?? []),
            ]));
            $member = [
                ...$member,
                'salesforce_user_id' => $representativeId,
                'economic_identity_representative_id' => $representativeId,
                'economic_identity_account_ids' => $accountIds,
                'economic_identity' => $identity,
            ];

            if (! $consolidated->has($representativeId)) {
                $consolidated->put($representativeId, $member);

                continue;
            }

            $existing = $consolidated->get($representativeId);
            $existingIntervals = collect($existing['coverage_intervals'] ?? []);
            $memberIntervals = collect($member['coverage_intervals'] ?? []);
            $mergedIntervals = $existingIntervals
                ->concat($memberIntervals)
                ->unique(fn (mixed $interval): string => is_array($interval)
                    ? implode('|', [(string) ($interval['from'] ?? ''), (string) ($interval['to'] ?? ''), (string) ($interval['source'] ?? '')])
                    : serialize($interval))
                ->values()
                ->all();
            $provisional = ($existing['operational_provisional'] ?? true) || ($member['operational_provisional'] ?? true);
            $conflict = ($existing['coverage_conflict'] ?? false) || ($member['coverage_conflict'] ?? false);
            $consolidated->put($representativeId, [
                ...$existing,
                'salesforce_user_id' => $representativeId,
                'member_name' => $existing['member_name'] ?? $member['member_name'] ?? null,
                'economic_identity_account_ids' => array_values(array_unique([
                    ...($existing['economic_identity_account_ids'] ?? []),
                    ...$accountIds,
                ])),
                'coverage_intervals' => $mergedIntervals,
                'operational_provisional' => $provisional,
                'coverage_conflict' => $conflict,
                'is_operational_member' => ($existing['is_operational_member'] ?? false) || ($member['is_operational_member'] ?? false),
                'sources' => array_values(array_unique([
                    ...($existing['sources'] ?? []),
                    ...($member['sources'] ?? []),
                ])),
            ]);
        }

        return $consolidated;
    }

    private function approvedCreatedDate(?SalesforceUser $user): ?CarbonImmutable
    {
        if ($user === null
            || $user->employment_date_evidence_status !== 'approved'
            || $user->employment_date_field !== 'CreatedDate'
            || $user->employment_date_source !== 'salesforce.User.CreatedDate') {
            return null;
        }

        try {
            return $user->created_date !== null
                ? CarbonImmutable::instance($user->created_date)
                : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeName(string $value): string
    {
        return Str::of($value)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->value();
    }

    private function verifiedCoverageCoversPeriod(
        Collection $memberRows,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
    ): bool {
        $cursor = $periodStart;

        foreach ($memberRows
            ->filter(fn (CommercialCommissionRosterMember $row): bool => $row->history_verified)
            ->sortBy('coverage_from') as $row) {
            $from = $this->asImmutableDate($row->coverage_from);
            if ($from === null) {
                continue;
            }
            $to = $row->coverage_to === null
                ? $periodEnd
                : $this->asImmutableDate($row->coverage_to);
            if ($to === null) {
                continue;
            }
            if ($from->lessThan($periodStart)) {
                $from = $periodStart;
            }
            if ($to->greaterThan($periodEnd)) {
                $to = $periodEnd;
            }
            if (! $from->lessThan($to)) {
                continue;
            }
            if ($from->greaterThan($cursor)) {
                return false;
            }
            if ($to->greaterThan($cursor)) {
                $cursor = $to;
            }
            if (! $cursor->lessThan($periodEnd)) {
                return true;
            }
        }

        return false;
    }

    private function asImmutableDate(mixed $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            return $value instanceof \DateTimeInterface
                ? CarbonImmutable::instance($value)
                : CarbonImmutable::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{status: string, members: array<string, array<string, mixed>>, observed_members: array<string, array<string, mixed>>, verified_member_count: int, observed_member_count: int, evidence_count: int, issues: array<int, string>} */
    private function pendingResult(string $issue): array
    {
        return [
            'status' => 'pending',
            'members' => [],
            'observed_members' => [],
            'verified_member_count' => 0,
            'observed_member_count' => 0,
            'evidence_count' => 0,
            'issues' => [$issue],
        ];
    }

    private function intervalsOverlap(CommercialCommissionRosterMember $left, CommercialCommissionRosterMember $right): bool
    {
        if ($left->coverage_from === null || $right->coverage_from === null) {
            return false;
        }

        $leftTo = $left->coverage_to;
        $rightTo = $right->coverage_to;
        $latestFrom = $left->coverage_from->greaterThan($right->coverage_from)
            ? $left->coverage_from
            : $right->coverage_from;
        $earliestTo = match (true) {
            $leftTo === null => $rightTo,
            $rightTo === null => $leftTo,
            $leftTo->lessThan($rightTo) => $leftTo,
            default => $rightTo,
        };

        return $earliestTo === null || $latestFrom->lessThan($earliestTo);
    }
}
