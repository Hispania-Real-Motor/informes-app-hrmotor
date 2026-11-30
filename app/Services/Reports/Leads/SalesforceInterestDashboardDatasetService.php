<?php

namespace App\Services\Reports\Leads;

use App\Models\ReportSyncRun;
use App\Models\SalesforceInterest;
use App\Models\SalesforceInterestActivity;
use App\Models\SalesforceUser;
use App\Services\Salesforce\InterestGenerationReader;
use App\Support\ReportServerTiming;
use App\Support\ReportUserAccess;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class SalesforceInterestDashboardDatasetService extends SalesforceLeadDashboardDatasetService
{
    private const FUNCTIONAL_TIMEZONE = 'Europe/Madrid';

    private const STORAGE_TIMEZONE = 'UTC';

    private const COMMERCIAL_PROFILES = ['Compra/Venta', 'Comerciales Partner Community'];

    private ?array $sourceContext = null;

    private ?Collection $interestCommercialUsers = null;

    public function __construct(
        private readonly LeadDelegationNormalizer $interestDelegationNormalizer,
        private readonly LeadRecordTypeNormalizer $interestRecordTypeNormalizer,
        LeadDashboardAiInsightsService $aiInsights,
        LeadPortalResolver $portalResolver,
        ?LeadClassificationResolver $classificationResolver = null,
        private ?ObservedInterestDelegationResolver $observedDelegations = null,
    ) {
        parent::__construct(
            $interestDelegationNormalizer,
            $aiInsights,
            $interestRecordTypeNormalizer,
            $portalResolver,
            $classificationResolver,
        );
    }

    public function payload(Request $request, string $context = 'summary', ?ReportServerTiming $timing = null): array
    {
        $this->sourceContext = $this->resolveAlignedContext();
        $payload = parent::payload($request, $context, $timing);
        $this->assertContextStillCurrent($this->sourceContext);
        if (ReportUserAccess::isCommercial($request)) {
            $filters = $payload['summary']['filters'] ?? [];
            $filters['commercials'] = collect($payload['commercials'] ?? [])
                ->map(fn (array $row): array => ['id' => (string) ($row['group_key'] ?? ''), 'name' => (string) ($row['comercial'] ?? 'Comercial sin nombre')])
                ->filter(fn (array $row): bool => $row['id'] !== '')
                ->values()->all();
            $filters['commercial_delegations'] = collect($payload['commercial_delegations'] ?? [])
                ->pluck('commercial_delegation')->filter()->unique()->sort()->values()->all();
            $filters['zones'] = collect($payload['commercial_zones'] ?? [])
                ->pluck('zone')->filter()->unique()->sort()->values()->all();
            $filters['portals'] = collect($payload['portals'] ?? [])
                ->pluck('portal')->filter()->unique()->sort()->values()->all();
            $filters['lead_delegations'] = collect($payload['delegations'] ?? [])
                ->pluck('lead_delegation')->filter()->unique()->sort()->values()->all();
            $payload['summary']['filters'] = $filters;
            $payload['summary']['metadata_coverage'] = null;
        }
        if (($payload['summary']['empty'] ?? false) === true) {
            $payload['summary']['message'] = 'No hay Interests que coincidan con el periodo y los filtros seleccionados.';
        }
        $generation = app(InterestGenerationReader::class)->generation();
        $payload['summary']['generation_id'] = $generation->id;
        $payload['summary']['generation_stale'] = CarbonImmutable::parse($generation->cutoff_at, 'UTC')
            ->lt(CarbonImmutable::now('UTC')->subSeconds((int) config('salesforce.interest_stale_after_seconds', 7200)));
        $payload['summary']['functional_source'] = 'salesforce_interests';
        $payload['summary']['compatibility_aliases'] = ['portal' => 'source'];
        $payload['summary']['comparativa'] = collect($payload['summary']['comparativa'] ?? [])
            ->map(function (array $item): array {
                $item['metrica'] = $this->interestVocabulary((string) ($item['metrica'] ?? ''));

                return $item;
            })->all();
        foreach (['insights', 'executive_insights'] as $key) {
            $payload['summary'][$key] = collect($payload['summary'][$key] ?? [])->map(function (array $item): array {
                foreach (['titulo', 'problema_detectado', 'evidencia', 'recomendacion'] as $field) {
                    if (isset($item[$field])) {
                        $item[$field] = $this->interestVocabulary($item[$field]);
                    }
                }

                return $item;
            })->all();
        }

        return $payload;
    }

    public function filters(Request $request, string $context = 'summary'): array
    {
        $filters = parent::filters($request, $context);
        $filters['access_owner_key'] = ReportUserAccess::isCommercial($request)
            ? (ReportUserAccess::interestOwnerKey($request) ?? '__missing__')
            : null;

        return $filters;
    }

    public function executiveLeadTotal(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $f2 = $this->resolveF2Context();
        [$startUtc, $endUtc] = $this->utcBounds(['start' => $start, 'end' => $end]);
        $query = app(InterestGenerationReader::class)->eloquent()
            ->where('is_deleted', false)
            ->where('functional_created_at', '>=', $startUtc)
            ->where('functional_created_at', '<=', $endUtc);
        $value = (clone $query)->count();
        $coverage = [
            'total' => $value,
            'without_synced_at' => (clone $query)->whereNull('synced_at')->count(),
            'without_last_modified_at' => (clone $query)->whereNull('salesforce_last_modified_at')->count(),
        ];

        $this->beforeExecutiveSourceValidation();
        $this->assertF2StillCurrent($f2);

        return [
            'value' => $value,
            'coverage' => $coverage,
            'source_cutoff' => [
                'dataset_cutoff_at' => $this->utcIso($f2->source_cutoff_at),
                'salesforce_leads_synced_at' => $this->utcIso($f2->source_cutoff_at),
                'activities_synced_at' => null,
                'sync_run_id' => $f2->id,
                'sync_run_status' => $f2->status,
            ],
        ];
    }

    public function kpiAudit(Request $request): array
    {
        $metric = $this->resolveAuditMetric($request->string('metric')->toString());
        $items = $this->kpiAuditRows($request)->all();

        return [
            'ok' => true,
            'metric' => $metric,
            'metric_label' => $this->interestVocabulary($this->auditMetricLabel($metric)),
            'periodo_actual' => $this->auditPeriodPayload($this->periods($this->filters($request, 'summary'))['current']),
            'total' => count($items),
            'items' => $items,
        ];
    }

    public function kpiAuditRows(Request $request): LazyCollection
    {
        $context = $this->resolveAlignedContext();
        $filters = $this->filters($request, 'summary');
        $period = $this->periods($filters)['current'];
        $metric = $this->resolveAuditMetric($request->string('metric')->toString());

        $rows = $this->auditRows($period, $context, true)->filter(function (array $interest) use ($filters, $metric): bool {
            return $this->passesFilters($interest['_decorated'], $filters)
                && $this->qualifiesAuditMetric($interest['_decorated'], $metric);
        })->map(fn (array $interest): array => $this->kpiAuditRow($interest, $metric));

        return $this->validatedRows($rows, $context);
    }

    public function leadAudit(array $salesforceIds, ?Request $request = null): array
    {
        $this->sourceContext = $this->resolveAlignedContext();
        $ids = collect($salesforceIds)->map(fn (mixed $id) => trim((string) $id))->filter()->unique()->take(200)->values();
        $rows = app(InterestGenerationReader::class)->eloquent()->whereIn('salesforce_id', $ids)->get()->keyBy('salesforce_id');
        $summaries = $this->activitySummaries($this->sourceContext['f5']->id, $ids->all());
        $filters = $request ? $this->filters($request, 'summary') : null;

        $result = [
            'ok' => true,
            'items' => $ids->map(function (string $id) use ($rows, $summaries, $filters): ?array {
                /** @var SalesforceInterest|null $row */
                $row = $rows->get($id);
                if ($row === null) {
                    return ['salesforce_id' => $id, 'exists_local' => false, 'salesforce_state' => 'not_synchronized'];
                }

                $decorated = $this->decorateLead($row, $summaries->get($id));
                if ($filters !== null && ! $this->passesAccessScope($decorated, $filters)) {
                    return null;
                }

                return [
                    'salesforce_id' => $id,
                    'exists_local' => true,
                    'salesforce_state' => $row->is_deleted ? 'deleted' : 'active_at_last_sync',
                    'functional_created_at' => $this->utcIso($row->functional_created_at),
                    'salesforce_created_at' => $this->utcIso($row->salesforce_created_at),
                    'status' => $row->status,
                    'type' => $row->type,
                    'source' => $row->source,
                    'original_source' => $row->original_source,
                    'medium' => $row->medium,
                    'channel' => $row->channel,
                    'origin_delegation' => $row->origin_delegation,
                    'owner_salesforce_id' => $row->owner_salesforce_id,
                    'owner_name' => $row->owner_name,
                    'is_deleted' => (bool) $row->is_deleted,
                    'salesforce_deleted_at' => $this->utcIso($row->salesforce_deleted_at),
                    'deletion_detection_source' => $row->deletion_detection_source,
                    'total_direct_activities' => $decorated['total_actividades'],
                    'last_functional_activity_at' => $this->auditDateValue($decorated['fecha_ultima_actividad']),
                    'source_interest_sync_run_id' => $this->sourceContext['f2']->id,
                    'source_activity_run_id' => $this->sourceContext['f5']->id,
                ];
            })->filter()->values()->all(),
        ];
        $this->assertContextStillCurrent($this->sourceContext);

        return $result;
    }

    public function reconciliationAudit(Request $request): array
    {
        return $this->reconciliationAuditRows($request)->all();
    }

    public function reconciliationAuditRows(Request $request): LazyCollection
    {
        $context = $this->resolveAlignedContext();
        $filters = $this->filters($request, 'summary');
        $period = $this->periods($filters)['current'];

        $rows = $this->auditRows($period, $context, false)
            ->filter(fn (array $interest): bool => $this->passesAccessScope($interest['_decorated'], $filters))
            ->map(fn (array $interest): array => $this->reconciliationAuditRow($interest, $filters));

        return $this->validatedRows($rows, $context);
    }

    public function decorateLead(mixed $interest, mixed $summary = null, ?CarbonInterface $referenceDate = null): array
    {
        $referenceDate = $referenceDate ? CarbonImmutable::parse($referenceDate) : CarbonImmutable::now();
        $status = trim((string) data_get($interest, 'status'));
        $typeRaw = $this->cleanValue(data_get($interest, 'type'));
        $typeNormalized = $this->interestRecordTypeNormalizer->normalize($typeRaw);
        $originDelegation = $this->interestDelegationNormalizer->normalize($this->cleanValue(data_get($interest, 'origin_delegation')));
        $ownerId = $this->cleanValue(data_get($interest, 'owner_salesforce_id'));
        $ownerName = $this->cleanValue(data_get($interest, 'owner_name'));
        $commercial = $ownerId ? $this->commercialUsers()->get($ownerId) : null;
        $ownerKey = ObservedInterestOwnerProjection::ownerKey($ownerId);
        $commercialName = $this->cleanValue(data_get($commercial, 'name'));
        $isTechnicalOwner = InterestTechnicalOwnerClassifier::isTechnical($ownerId, $ownerName)
            || InterestTechnicalOwnerClassifier::isTechnical($ownerId, $commercialName);
        $visibleOwnerName = $commercialName ?? $ownerName;
        if (blank($visibleOwnerName) || preg_match('/^[A-Za-z0-9]{15,18}$/', (string) $visibleOwnerName) === 1) {
            $visibleOwnerName = 'Comercial sin nombre';
        }
        $commercialDelegation = $this->interestDelegationNormalizer->normalize(data_get($commercial, 'user_delegation'));
        if (str_ends_with($commercialDelegation['delegation'], ' General')) {
            $commercialDelegation = $this->interestDelegationNormalizer->normalize(null);
        }
        $observedDelegation = ($this->observedDelegations ??= app(ObservedInterestDelegationResolver::class))
            ->resolve($ownerId, $ownerName, $referenceDate);
        if ($observedDelegation !== null) {
            $commercialDelegation = [
                'raw' => $observedDelegation['delegation'],
                'delegation' => $observedDelegation['delegation'],
                'group' => $observedDelegation['group'],
                'zone' => $observedDelegation['zone'],
                'is_classified' => true,
                'raw_unmapped' => null,
            ];
        }
        $totalActivities = (int) (data_get($summary, 'total_actividades') ?? 0);
        $lastActivity = data_get($summary, 'fecha_ultima_actividad');
        $lastActivityAt = $lastActivity ? CarbonImmutable::parse($lastActivity) : null;
        $hasRecentActivity = $lastActivityAt !== null
            && $lastActivityAt->lessThanOrEqualTo($referenceDate)
            && $lastActivityAt->greaterThanOrEqualTo($referenceDate->subDays(3));
        $isPotential = $status === 'Potencial';
        $isUnassigned = $isPotential && $isTechnicalOwner;
        $source = $this->cleanValue(data_get($interest, 'source')) ?? 'Sin clasificar';
        $channel = $this->cleanValue(data_get($interest, 'channel'));

        return [
            'id' => data_get($interest, 'id'),
            'salesforce_id' => data_get($interest, 'salesforce_id'),
            'lead_name' => null,
            'created_date' => data_get($interest, 'functional_created_at'),
            'salesforce_created_at' => data_get($interest, 'salesforce_created_at'),
            'status' => $status,
            'lead_type' => $typeRaw,
            'lead_type_raw' => $typeRaw,
            'lead_type_normalized' => $typeNormalized,
            'owner_id' => $ownerId,
            'owner_name' => $ownerName,
            'original_source' => data_get($interest, 'original_source'),
            'medio_efectivo' => data_get($interest, 'medium'),
            'is_convertido' => $status === 'Convertido',
            'is_descartado' => $status === 'Descartado',
            'is_potencial' => $isPotential,
            'is_potencial_sin_trabajar' => $isPotential && ! $isUnassigned && ($totalActivities === 0 || ! $hasRecentActivity),
            'is_lead_sin_asignar' => $isUnassigned,
            'is_gestionado' => in_array($status, ['Convertido', 'Descartado'], true) || ($isPotential && $hasRecentActivity),
            'is_llamada' => $channel === 'Llamada',
            'is_formulario' => $channel === 'Formulario',
            'canal' => $channel,
            'portal' => $source,
            'portal_resolution_source' => 'salesforce_interests.source',
            'grupo_portal' => $source,
            'lead_delegation' => $originDelegation['delegation'],
            'lead_group' => $originDelegation['group'],
            'lead_zone' => $originDelegation['zone'],
            'lead_delegation_raw' => $originDelegation['raw'],
            'lead_delegation_is_classified' => $originDelegation['is_classified'],
            'lead_delegation_effective_source' => 'salesforce_interests.origin_delegation',
            'lead_access_delegation' => $originDelegation['delegation'],
            'commercial_delegation' => $commercialDelegation['delegation'],
            'commercial_group' => $commercialDelegation['group'],
            'commercial_zone' => $commercialDelegation['zone'],
            'commercial_delegation_raw' => $commercialDelegation['raw'],
            'commercial_delegation_is_classified' => $commercialDelegation['is_classified'],
            'zona' => $commercialDelegation['zone'],
            'gestor_id' => $ownerId,
            'gestor_nombre' => $visibleOwnerName,
            'gestor_es_comercial' => $commercial !== null && ! $isTechnicalOwner,
            'is_without_eligible_commercial' => $commercial === null || $isTechnicalOwner,
            'is_without_commercial_delegation' => $commercial !== null && ! $isTechnicalOwner && ! $commercialDelegation['is_classified'],
            'owner_key' => $ownerKey,
            'owner_is_technical' => $isTechnicalOwner,
            'is_unclassified' => ! $originDelegation['is_classified'],
            'is_exposicion' => false,
            'total_actividades' => $totalActivities,
            'fecha_ultima_actividad' => $lastActivityAt,
            'synced_at' => data_get($interest, 'synced_at'),
            'salesforce_last_modified_at' => data_get($interest, 'salesforce_last_modified_at'),
            'is_deleted' => (bool) data_get($interest, 'is_deleted', false),
            'salesforce_deleted_at' => data_get($interest, 'salesforce_deleted_at'),
            'deletion_detection_source' => data_get($interest, 'deletion_detection_source'),
        ];
    }

    protected function eachPeriodLead(array $period, callable $callback): void
    {
        $context = $this->sourceContext ??= $this->resolveAlignedContext();
        $referenceDate = $this->functionalBoundary($period['end']);
        [$startUtc, $endUtc] = $this->utcBounds($period);

        app(InterestGenerationReader::class)->eloquent()
            ->where('is_deleted', false)
            ->where('functional_created_at', '>=', $startUtc)
            ->where('functional_created_at', '<=', $endUtc)
            ->orderBy('id')
            ->chunkById(1000, function (Collection $rows) use ($callback, $context, $referenceDate): void {
                $summaries = $this->activitySummaries($context['f5']->id, $rows->pluck('salesforce_id')->all());
                foreach ($rows as $row) {
                    $callback($this->decorateLead($row, $summaries->get($row->salesforce_id), $referenceDate));
                }
            });
    }

    protected function dataVersion(): array
    {
        $context = $this->sourceContext ??= $this->resolveAlignedContext();

        return [
            'interest_sync_run_id' => $context['f2']->id,
            'interest_cutoff' => $this->utcIso($context['f2']->source_cutoff_at),
            'activity_run_id' => $context['f5']->id,
            'activity_cutoff' => $this->utcIso($context['f5']->source_cutoff_at),
            'users_version' => SalesforceUser::query()->max('updated_at'),
        ];
    }

    protected function lastUpdated(): ?CarbonImmutable
    {
        $updated = app(InterestGenerationReader::class)->eloquent()->max('updated_at');

        return $updated ? CarbonImmutable::parse($updated) : null;
    }

    protected function syncMetadata(array $period): array
    {
        $context = $this->sourceContext ??= $this->resolveAlignedContext();
        [$startUtc, $endUtc] = $this->utcBounds($period);
        $query = app(InterestGenerationReader::class)->eloquent()->where('is_deleted', false)
            ->where('functional_created_at', '>=', $startUtc)
            ->where('functional_created_at', '<=', $endUtc);

        return [
            'salesforce_leads_synced_at' => $this->utcIso($context['f2']->source_cutoff_at),
            'activities_synced_at' => $this->utcIso($context['f5']->source_cutoff_at),
            'dataset_generated_at' => CarbonImmutable::now(self::FUNCTIONAL_TIMEZONE)->toIso8601String(),
            'dataset_cutoff_at' => $this->utcIso($context['f2']->source_cutoff_at),
            'period_start' => $this->functionalBoundary($period['start'])->toIso8601String(),
            'period_end' => $this->functionalBoundary($period['end'])->toIso8601String(),
            'timezone' => self::FUNCTIONAL_TIMEZONE,
            'sync_run_id' => $context['f2']->id,
            'sync_run_status' => 'completed',
            'interest_sync_run_id' => $context['f2']->id,
            'interest_activity_run_id' => $context['f5']->id,
            'activity_alignment_status' => 'aligned',
            'metadata_coverage' => [
                'total' => (clone $query)->count(),
                'without_synced_at' => (clone $query)->whereNull('synced_at')->count(),
                'without_last_modified_at' => (clone $query)->whereNull('salesforce_last_modified_at')->count(),
            ],
        ];
    }

    protected function beforeExecutiveSourceValidation(): void
    {
        // Test seam: the production path performs no work between the count and F2 revalidation.
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function utcBounds(array $period): array
    {
        return [
            $this->functionalBoundary($period['start'])->setTimezone(self::STORAGE_TIMEZONE),
            $this->functionalBoundary($period['end'])->setTimezone(self::STORAGE_TIMEZONE),
        ];
    }

    private function functionalBoundary(mixed $value): CarbonImmutable
    {
        $date = CarbonImmutable::parse($value);

        return $date->getTimezone()->getName() === self::FUNCTIONAL_TIMEZONE
            ? $date
            : $date->shiftTimezone(self::FUNCTIONAL_TIMEZONE);
    }

    private function utcIso(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            CarbonImmutable::parse($value)->format('Y-m-d H:i:s'),
            self::STORAGE_TIMEZONE,
        )->toIso8601String();
    }

    private function auditRows(array $period, array $context, bool $activeOnly): LazyCollection
    {
        [$startUtc, $endUtc] = $this->utcBounds($period);

        return LazyCollection::make(function () use ($startUtc, $endUtc, $context, $activeOnly): \Generator {
            $buffer = [];
            $query = app(InterestGenerationReader::class)->eloquent()
                ->where('functional_created_at', '>=', $startUtc)
                ->where('functional_created_at', '<=', $endUtc)
                ->orderBy('id');
            if ($activeOnly) {
                $query->where('is_deleted', false);
            }

            foreach ($query->lazyById(1000) as $row) {
                $buffer[] = $row;
                if (count($buffer) < 1000) {
                    continue;
                }

                yield from $this->decorateAuditChunk(collect($buffer), $context);
                $buffer = [];
            }
            if (! empty($buffer)) {
                yield from $this->decorateAuditChunk(collect($buffer), $context);
            }
        });
    }

    private function validatedRows(LazyCollection $rows, array $context): LazyCollection
    {
        return LazyCollection::make(function () use ($rows, $context): \Generator {
            foreach ($rows as $row) {
                yield $row;
            }

            $this->assertContextStillCurrent($context);
        });
    }

    private function decorateAuditChunk(Collection $rows, array $context): \Generator
    {
        $summaries = $this->activitySummaries($context['f5']->id, $rows->pluck('salesforce_id')->all());
        foreach ($rows as $row) {
            yield [
                '_model' => $row,
                '_decorated' => $this->decorateLead($row, $summaries->get($row->salesforce_id)),
                '_context' => $context,
            ];
        }
    }

    private function kpiAuditRow(array $record, string $metric): array
    {
        $interest = $record['_decorated'];
        $context = $record['_context'];

        return [
            'metric' => $metric,
            'metric_label' => $this->interestVocabulary($this->auditMetricLabel($metric)),
            'interest_id' => $interest['salesforce_id'],
            'functional_created_at' => $this->utcIso($interest['created_date']),
            'salesforce_created_at' => $this->utcIso($interest['salesforce_created_at']),
            'status' => $interest['status'],
            'type_raw' => $interest['lead_type_raw'],
            'type_normalized' => $interest['lead_type_normalized'],
            'source' => $interest['portal'],
            'original_source' => $interest['original_source'],
            'medium' => $interest['medio_efectivo'],
            'channel' => $interest['canal'],
            'origin_delegation_raw' => $interest['lead_delegation_raw'],
            'origin_delegation_normalized' => $interest['lead_delegation'],
            'owner_id' => $interest['owner_id'],
            'owner_name' => $interest['owner_name'],
            'effective_commercial_id' => $interest['gestor_id'],
            'effective_commercial_name' => $interest['gestor_nombre'],
            'commercial_delegation' => $interest['commercial_delegation'],
            'commercial_zone' => $interest['commercial_zone'],
            'is_deleted' => $interest['is_deleted'],
            'salesforce_deleted_at' => $this->utcIso($interest['salesforce_deleted_at']),
            'deletion_detection_source' => $interest['deletion_detection_source'],
            'total_direct_activities' => $interest['total_actividades'],
            'last_functional_activity_at' => $this->auditDateValue($interest['fecha_ultima_actividad']),
            'source_interest_sync_run_id' => $context['f2']->id,
            'source_activity_run_id' => $context['f5']->id,
        ];
    }

    private function reconciliationAuditRow(array $record, array $filters): array
    {
        $interest = $record['_decorated'];
        $row = $record['_model'];
        $reasons = $this->interestFilterExclusionReasons($interest, $filters);
        if ($row->is_deleted) {
            array_unshift($reasons, 'deleted');
        }

        return array_merge($this->kpiAuditRow($record, 'leads_totales'), [
            'exclusion_reasons' => array_values(array_unique($reasons)),
            'included_in_active_dataset' => $reasons === [],
        ]);
    }

    /** @return list<string> */
    private function interestFilterExclusionReasons(array $interest, array $filters): array
    {
        $reasons = [];
        if ($filters['portal'] && $interest['portal'] !== $filters['portal']) {
            $reasons[] = 'source';
        }
        if ($filters['lead_delegation'] && $interest['lead_delegation'] !== $filters['lead_delegation']) {
            $reasons[] = 'origin_delegation';
        }
        if (! $this->passesLeadTypeFilter($interest['lead_type_normalized'], $filters['lead_type'])) {
            $reasons[] = 'type';
        }
        if ($filters['commercial_delegation'] && $interest['commercial_delegation'] !== $filters['commercial_delegation']) {
            $reasons[] = 'commercial_delegation';
        }
        if ($filters['zone'] && $interest['commercial_zone'] !== $filters['zone']) {
            $reasons[] = 'zone';
        }
        if ($filters['commercial'] && $interest['gestor_id'] !== $filters['commercial']) {
            $reasons[] = 'commercial';
        }

        return $reasons;
    }

    private function auditPeriodPayload(array $period): array
    {
        return [
            'inicio' => $this->functionalBoundary($period['start'])->toDateString(),
            'fin' => $this->functionalBoundary($period['end'])->toDateString(),
        ];
    }

    private function activitySummaries(int $runId, array $interestIds): Collection
    {
        return SalesforceInterestActivity::query()
            ->where('activity_run_id', $runId)
            ->where('relationship_status', 'resolved')
            ->where('activity_is_deleted', false)
            ->whereIn('interest_salesforce_id', $interestIds)
            ->get(['interest_salesforce_id', 'activity_kind', 'activity_date', 'start_datetime', 'salesforce_created_at'])
            ->groupBy('interest_salesforce_id')
            ->map(function (Collection $activities): array {
                $dated = $activities->map(function (SalesforceInterestActivity $activity): ?array {
                    if ($activity->activity_kind === 'Task' && $activity->activity_date !== null) {
                        $createdAt = $this->databaseUtcInstant($activity->salesforce_created_at);

                        return [
                            'functional' => CarbonImmutable::parse(
                                $activity->activity_date->toDateString(),
                                self::FUNCTIONAL_TIMEZONE,
                            )->startOfDay(),
                            'tie_breaker' => $createdAt?->getTimestamp() ?? 0,
                            'ordering_created_at' => $createdAt,
                        ];
                    }

                    if ($activity->activity_kind === 'Event' && $activity->start_datetime !== null) {
                        $functional = $this->databaseUtcInstant($activity->start_datetime)?->setTimezone(self::FUNCTIONAL_TIMEZONE);

                        return $functional === null ? null : [
                            'functional' => $functional,
                            'tie_breaker' => $functional->getTimestamp(),
                            'ordering_created_at' => null,
                        ];
                    }

                    return null;
                })->filter();

                $latest = $dated->sortByDesc(fn (array $date): array => [
                    $date['functional']->getTimestamp(),
                    $date['tie_breaker'],
                ])->first();

                return [
                    'total_actividades' => $activities->count(),
                    'fecha_ultima_actividad' => $latest['functional'] ?? null,
                    'fecha_ultima_actividad_desempate' => $latest['ordering_created_at'] ?? null,
                ];
            });
    }

    private function databaseUtcInstant(mixed $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        return CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            CarbonImmutable::parse($value)->format('Y-m-d H:i:s'),
            self::STORAGE_TIMEZONE,
        );
    }

    private function resolveAlignedContext(): array
    {
        $reader = app(InterestGenerationReader::class);

        return ['f2' => $reader->f2(), 'f5' => $reader->f5()];
    }

    private function resolveF2Context(): ReportSyncRun
    {
        return app(InterestGenerationReader::class)->f2();
    }

    private function assertF2StillCurrent(ReportSyncRun $expected): void
    {
        $current = $this->resolveF2Context();
        if ($current->id !== $expected->id
            || ! $current->source_cutoff_at->equalTo($expected->source_cutoff_at)) {
            throw new InterestDatasetUnavailable('Interest source changed during dataset construction.');
        }
    }

    private function assertContextStillCurrent(array $context): void
    {
        $current = $this->resolveAlignedContext();
        if ($current['f2']->id !== $context['f2']->id
            || ! $current['f2']->source_cutoff_at->equalTo($context['f2']->source_cutoff_at)
            || $current['f5']->id !== $context['f5']->id) {
            throw new InterestDatasetUnavailable('Interest dashboard sources changed during dataset construction.');
        }
    }

    private function commercialUsers(): Collection
    {
        return $this->interestCommercialUsers ??= SalesforceUser::query()
            ->where('is_active', true)
            ->whereIn('profile_name', self::COMMERCIAL_PROFILES)
            ->get(['salesforce_id', 'name', 'profile_name', 'user_delegation'])
            ->keyBy('salesforce_id');
    }

    protected function passesAccessScope(array $interest, array $filters): bool
    {
        if (array_key_exists('access_owner_key', $filters)
            && filled($filters['access_owner_key'])
            && ($interest['owner_key'] ?? 'missing') !== $filters['access_owner_key']) {
            return false;
        }

        if (filled($filters['access_commercial'] ?? null)
            && $interest['gestor_id'] !== $filters['access_commercial']) {
            return false;
        }
        if (filled($filters['access_zone'] ?? null)
            && $interest['commercial_zone'] !== $filters['access_zone']) {
            return false;
        }
        if (filled($filters['access_delegation'] ?? null)
            && $interest['commercial_delegation'] !== $filters['access_delegation']
            && $interest['lead_access_delegation'] !== $filters['access_delegation']) {
            return false;
        }

        return true;
    }

    private function cleanValue(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function auditDateValue(mixed $value): ?string
    {
        return blank($value) ? null : CarbonImmutable::parse($value)->toIso8601String();
    }

    private function interestVocabulary(string $value): string
    {
        return str_replace(
            ['Leads', 'leads', 'Lead', 'lead', 'Portales', 'portales', 'Portal', 'portal'],
            ['Intereses', 'intereses', 'Interest', 'Interest', 'Fuentes', 'fuentes', 'Fuente', 'fuente'],
            $value,
        );
    }
}
