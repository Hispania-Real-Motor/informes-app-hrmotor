<?php

namespace App\Services\Reports\Leads;

use App\Support\ReportUserAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Read model for the administrative October/November 2026 dashboard.
 *
 * It deliberately queries the validated categorical projection only. The
 * monthly F2/F2M/F5 journals remain an administrative-validation concern and
 * are never read while serving an HTTP report.
 */
final class October2026ProvisionalInterestDashboardDatasetService
{
    private const SCOPE = 'october_2026_provisional';

    /** @var array<string, list<string>> */
    private array $technicalOwnerKeysByScope = [];

    /** @var array<string, array<string, string>> */
    private array $ownerLabelsByProjection = [];

    /** @var array<string, array<string, array{delegation:string,group:string,zone:?string,team:string}>> */
    private array $observedDelegationsByScope = [];

    /** @var array<string, string> */
    private const FILTER_COLUMNS = [
        'lead_type' => 'interest_type',
        'lead_delegation' => 'origin_delegation',
        'group' => 'origin_group',
        'zone' => 'origin_zone',
        // Keep the original dashboard query contract: its Fuente control is
        // named "portal" even though the projection stores the source field.
        'portal' => 'source',
        'medium' => 'medium',
        'channel' => 'channel',
        'status' => 'interest_status',
        'commercial' => 'owner_key',
        'commercial_delegation' => 'commercial_delegation',
    ];

    public function __construct(
        private readonly October2026ProvisionalInterestReader $reader,
        private readonly MonthlyInterestProvisionalReader $monthlyReader,
        private readonly OperationalInterestMonthlyReader $operationalReader,
        private readonly ObservedInterestDelegationResolver $observedDelegations,
    ) {}

    /** @return array<string, mixed> */
    public function summary(Request $request): array
    {
        $snapshot = $this->snapshot($request);
        $isCommercial = ReportUserAccess::isCommercial($request);
        $rows = $this->filteredRows($snapshot, $request);
        $bucket = $this->bucket($rows, $this->hasOwners($snapshot), $this->hasActivity($snapshot), $this->hasKpis($snapshot));
        $overview = $snapshot['overview'];
        $filters = $this->filterOptions($snapshot, $request);
        $period = $overview['period'];
        $start = CarbonImmutable::parse($period['start_utc'], 'UTC')->setTimezone('Europe/Madrid');
        $end = CarbonImmutable::parse($period['end_utc'], 'UTC')->setTimezone('Europe/Madrid')->subDay();
        $label = $period['label'];

        $this->assertCurrent($snapshot);

        return [
            'ok' => true,
            'provisional' => true,
            'generation_id' => $snapshot['projection_key'],
            'dataset_cutoff_at' => null,
            'dataset_generated_at' => $overview['validated_at'] ?? null,
            'dataset_timezone' => 'Europe/Madrid',
            'periodo_actual' => ['inicio' => $start->toDateString(), 'fin' => $end->toDateString(), 'etiqueta' => $label],
            'periodo_comparado' => null,
            'empty' => $bucket['leads_totales'] === 0,
            'message' => $bucket['leads_totales'] === 0 ? 'No hay Intereses que coincidan con los filtros del mes.' : null,
            'kpis' => $bucket,
            'activity_coverage' => $this->hasActivity($snapshot) && ! $isCommercial ? [
                'complete' => $snapshot['activity_coverage_complete'],
                'verified' => $snapshot['activity_verified_count'],
                'quarantined' => $snapshot['activity_quarantined_count'],
            ] : null,
            'kpi_evidence' => $this->hasKpis($snapshot) ? [
                'reference_at' => $snapshot['kpi_reference_at'],
                'commercial_users_observed_at' => $isCommercial ? null : $snapshot['commercial_users_observed_at'],
                'commercial_scope' => $isCommercial,
                'activity_complete' => $isCommercial ? null : $snapshot['activity_coverage_complete'],
                'management_complete_for_filter' => $bucket['gestionados'] !== null,
            ] : null,
            'comparativa' => [],
            'insights' => [],
            'filters' => $filters,
            'availability' => [
                'commercials' => $this->hasOwners($snapshot) ? (isset($snapshot['operational_month']) ? 'Propietarios observados en la sincronización operativa; asignación histórica no certificada.' : 'Propietarios observados en F2M; la asignación histórica no está certificada.') : 'Sin datos suficientes de propietarios para este mes.',
                'activity' => $this->hasActivity($snapshot)
                    ? ($snapshot['activity_coverage_complete'] ? 'Cobertura observable completa. ' : 'Cobertura parcial: recuentos mínimos observados; actividades en cuarentena. ').'Task/Event vinculadas por WhatId a la cohorte de Intereses del mes seleccionado, con fechas de actividad no restringidas al mes; el comercial ejecutor no está acreditado.'
                    : 'Sin inventario Task/Event operativo completo para esta versión de Intereses.',
                'comparison' => 'Sin datos suficientes para comparar con otro período.',
            ],
            'coverage' => $isCommercial ? [
                'eligible_active_matching' => $bucket['leads_totales'],
                'scope' => 'authenticated_commercial',
            ] : $overview['coverage'],
        ];
    }

    /** @return array{items:list<array<string,int|float|string>>} */
    public function delegationRows(Request $request): array
    {
        $snapshot = $this->snapshot($request);
        $items = $this->groupedBuckets($this->filteredRows($snapshot, $request), 'origin_delegation', 'delegacion', $this->hasOwners($snapshot), $this->hasActivity($snapshot), $this->hasKpis($snapshot));
        $this->assertCurrent($snapshot);

        return ['items' => $items];
    }

    /** @return array{items:list<array<string,int|float|string>>} */
    public function sourceRows(Request $request): array
    {
        $snapshot = $this->snapshot($request);
        $items = $this->groupedBuckets($this->filteredRows($snapshot, $request), 'source', 'portal', $this->hasOwners($snapshot), $this->hasActivity($snapshot), $this->hasKpis($snapshot));
        $this->assertCurrent($snapshot);

        return ['items' => $items];
    }

    /** @return array{ok:bool,zones:list<array{}>,delegations:list<array{}>,commercials:list<array{}>,items:list<array{}>,message:string} */
    public function commercialRows(Request $request): array
    {
        $snapshot = $this->snapshot($request);
        if (! $this->hasOwners($snapshot)) {
            $this->assertCurrent($snapshot);

            return ['ok' => true, 'zones' => [], 'delegations' => [], 'commercials' => [], 'items' => [], 'message' => 'Sin datos suficientes de propietarios para este mes.'];
        }
        $labels = $this->ownerLabels($snapshot);
        $technicalOwnerKeys = $this->technicalOwnerKeys($labels);
        $observedDelegations = $this->observedDelegations($snapshot, $request, $labels);
        $rows = $this->filteredRows($snapshot, $request);
        $commercialRows = (clone $rows)
            ->where('owner_is_technical', false)
            ->whereNotNull('owner_key')
            ->where('owner_key', '<>', 'missing');
        if ($technicalOwnerKeys !== []) {
            $commercialRows->whereNotIn('owner_key', $technicalOwnerKeys);
        }
        $delegationExpression = $this->effectiveColumnExpression('commercial_delegation', $observedDelegations);
        $zoneExpression = $this->effectiveColumnExpression('commercial_zone', $observedDelegations);
        $commercials = (clone $commercialRows)->select(['owner_key'])
            ->selectRaw($delegationExpression['sql'].' as effective_commercial_delegation', $delegationExpression['bindings'])
            ->selectRaw($zoneExpression['sql'].' as effective_commercial_zone', $zoneExpression['bindings'])
            ->selectRaw('COUNT(*) as leads_totales')
            ->selectRaw("SUM(CASE WHEN interest_status = 'Convertido' THEN 1 ELSE 0 END) as convertidos")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Descartado' THEN 1 ELSE 0 END) as descartados")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Potencial' THEN 1 ELSE 0 END) as potenciales");
        $commercials = $this->addKpiSelect($commercials, $this->hasKpis($snapshot))
            ->groupBy('owner_key')
            ->groupByRaw($delegationExpression['sql'], $delegationExpression['bindings'])
            ->groupByRaw($zoneExpression['sql'], $zoneExpression['bindings']);
        if ($observedDelegations !== []) {
            // MariaDB strict mode also requires the base columns used by the
            // ELSE branches in this per-owner aggregate.
            $commercials->groupBy('salesforce_interest_october_provisional_projection_rows.commercial_delegation')
                ->groupBy('salesforce_interest_october_provisional_projection_rows.commercial_zone');
        }
        $commercials = $commercials->orderByDesc('leads_totales')->get();
        $items = $commercials->map(function (object $row) use ($labels, $snapshot): array {
            $total = (int) $row->leads_totales;
            $converted = (int) $row->convertidos;
            $discarded = (int) $row->descartados;
            $key = (string) $row->owner_key;

            return [
                'group_key' => $key,
                'comercial' => $labels[$key] ?? 'Comercial sin nombre',
                'commercial_delegation' => (string) $row->effective_commercial_delegation,
                'zone' => (string) $row->effective_commercial_zone,
                'leads_totales' => $total,
                'convertidos' => $converted,
                'conversion_pct' => $this->percentage($converted, $total),
                'descartados' => $discarded,
                'descarte_pct' => $this->percentage($discarded, $total),
                'potenciales' => (int) $row->potenciales,
                ...$this->kpiValues($row, $total, $this->hasKpis($snapshot)),
            ];
        })->all();
        $delegationRows = (clone $commercialRows)->where(function (Builder $query) use ($delegationExpression): void {
            $query->whereRaw($delegationExpression['sql'].' IS NULL', $delegationExpression['bindings'])
                ->orWhereRaw($delegationExpression['sql'].' <> ?', [...$delegationExpression['bindings'], 'Asignación no acreditada']);
        });
        $delegations = $this->groupedCommercialBuckets($delegationRows, 'commercial_delegation', 'commercial_delegation', $this->hasKpis($snapshot), $observedDelegations);
        $zones = $this->groupedCommercialBuckets($commercialRows, 'commercial_zone', 'zone', $this->hasKpis($snapshot), $observedDelegations);
        $this->assertCurrent($snapshot);

        return [
            'ok' => true,
            'zones' => $zones,
            'delegations' => $delegations,
            'commercials' => $items,
            'items' => $items,
            'message' => isset($snapshot['operational_month'])
                ? 'Propietario observado durante la sincronización; delegación según el intervalo disponible en la observación.'
                : 'Propietario F2M observado; delegación según el intervalo disponible al corte funcional del mes.',
        ];
    }

    /** @return array{overview:array<string,mixed>,projection_key:string,integrity_revision:int} */
    private function snapshot(Request $request): array
    {
        $month = MonthlyInterestProvisionalPeriod::forKey($request->query('period'));
        $snapshot = $month !== null ? $this->monthlySnapshot($month) : $this->reader->dashboardProjection();
        $requested = $request->header('X-Interest-Generation');
        if ($requested !== null && ! hash_equals($snapshot['projection_key'], (string) $requested)) {
            throw new ProvisionalInterestSourceUnavailable;
        }
        if (ReportUserAccess::isCommercial($request) && ! $this->hasIdentifiableOwners($snapshot)) {
            throw new ProvisionalInterestSourceUnavailable;
        }

        return $snapshot;
    }

    /** @param array{year:int,month:int,flag:string,label:string} $month */
    private function monthlySnapshot(array $month): array
    {
        if ($this->operationalReader->hasActiveForMonth($month['year'], $month['month'])) {
            return $this->operationalReader->latestForMonth($month['year'], $month['month']);
        }

        if ($month['year'] === 2026 && $month['month'] === 10) {
            return $this->reader->dashboardProjection();
        }

        return $this->monthlyReader->latestForMonth($month['year'], $month['month']);
    }

    /** @param array{overview:array<string,mixed>,projection_key:string,integrity_revision:int} $snapshot */
    private function filteredRows(array $snapshot, Request $request): Builder
    {
        $rows = $this->projectionRows($snapshot, $request);
        $observedDelegations = $this->observedDelegations($snapshot, $request);
        if ($this->hasActivity($snapshot)) {
            $rows->leftJoin('salesforce_interest_operational_activity_summaries as activity_summary', function ($join) use ($snapshot): void {
                $join->on('activity_summary.interest_key', '=', 'salesforce_interest_october_provisional_projection_rows.interest_key')
                    ->where('activity_summary.run_id', '=', $snapshot['activity_run_id']);
            });
        }
        if ($this->hasKpis($snapshot)) {
            $rows->leftJoin('salesforce_interest_operational_kpi_rows as operational_kpi', function ($join) use ($snapshot): void {
                $join->on('operational_kpi.interest_key', '=', 'salesforce_interest_october_provisional_projection_rows.interest_key')
                    ->where('operational_kpi.projection_id', '=', $snapshot['kpi_projection_id']);
            });
        }

        foreach (self::FILTER_COLUMNS as $parameter => $column) {
            $value = trim($request->string($parameter)->toString());
            if ($value !== '' && $value !== 'all') {
                if (in_array($parameter, ['commercial', 'commercial_delegation'], true) && ! $this->hasOwners($snapshot)) {
                    throw new ProvisionalInterestSourceUnavailable;
                }
                if ($parameter === 'commercial_delegation' && $observedDelegations !== []) {
                    $expression = $this->effectiveColumnExpression($column, $observedDelegations);
                    $rows->whereRaw($expression['sql'].' = ?', [...$expression['bindings'], $this->filterValue($parameter, $value)]);
                } else {
                    $rows->where($column, $this->filterValue($parameter, $value));
                }
            }
        }

        return $rows;
    }

    /** @param array{overview:array<string,mixed>,projection_key:string,integrity_revision:int} $snapshot */
    private function filterOptions(array $snapshot, Request $request): array
    {
        if (ReportUserAccess::isCommercial($request)) {
            return [
                'lead_delegations' => $this->projectionLabels($snapshot, 'origin_delegation', $request),
                'groups' => $this->projectionLabels($snapshot, 'origin_group', $request),
                'zones' => $this->projectionLabels($snapshot, 'origin_zone', $request),
                'portals' => $this->projectionLabels($snapshot, 'source', $request),
                'sources' => $this->projectionLabels($snapshot, 'source', $request),
                'media' => $this->projectionLabels($snapshot, 'medium', $request),
                'channels' => $this->projectionLabels($snapshot, 'channel', $request),
                'statuses' => $this->projectionLabels($snapshot, 'interest_status', $request),
                'lead_types' => $this->projectionLabels($snapshot, 'interest_type', $request),
                'commercials' => $this->hasOwners($snapshot) ? $this->ownerFilterOptions($snapshot, $request) : [],
                'commercial_delegations' => $this->hasOwners($snapshot) ? $this->projectionLabels($snapshot, 'commercial_delegation', $request) : [],
            ];
        }

        $overview = $snapshot['overview'];
        $classification = $overview['classification'] ?? [];
        $functional = $overview['functional_kpis'] ?? [];

        return [
            'lead_delegations' => $this->labels($classification['by_delegation'] ?? [], 'delegation'),
            'groups' => $this->labels($classification['by_group'] ?? [], 'group'),
            'zones' => $this->labels($classification['by_zone'] ?? [], 'zone'),
            'portals' => $this->labels($functional['sources'] ?? [], 'source'),
            'sources' => $this->labels($functional['sources'] ?? [], 'source'),
            'media' => $this->labels($functional['media'] ?? [], 'medium'),
            'channels' => $this->labels($functional['channels'] ?? [], 'channel'),
            'statuses' => $this->labels($functional['statuses'] ?? [], 'status'),
            'lead_types' => $this->labels($functional['types'] ?? [], 'type'),
            'commercials' => $this->hasOwners($snapshot) ? $this->ownerFilterOptions($snapshot, $request) : [],
            'commercial_delegations' => $this->hasOwners($snapshot) ? $this->projectionLabels($snapshot, 'commercial_delegation', $request) : [],
        ];
    }

    private function bucket(Builder $rows, bool $hasOwners, bool $hasActivity, bool $hasKpis): array
    {
        $query = (clone $rows)->selectRaw('COUNT(*) as leads_totales')
            ->selectRaw("SUM(CASE WHEN interest_status = 'Convertido' THEN 1 ELSE 0 END) as convertidos")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Descartado' THEN 1 ELSE 0 END) as descartados")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Potencial' THEN 1 ELSE 0 END) as potenciales")
            ->selectRaw("SUM(CASE WHEN channel = 'Llamada' THEN 1 ELSE 0 END) as llamadas")
            ->selectRaw("SUM(CASE WHEN channel = 'Formulario' THEN 1 ELSE 0 END) as formularios")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Potencial' AND owner_is_technical = 1 THEN 1 ELSE 0 END) as leads_unassigned")
            ->selectRaw("SUM(CASE WHEN origin_delegation = 'Sin clasificar' THEN 1 ELSE 0 END) as unclassified");
        if ($hasActivity) {
            $query->selectRaw('SUM(COALESCE(activity_summary.activities, 0)) as activities')
                ->selectRaw('SUM(CASE WHEN activity_summary.activities > 0 THEN 1 ELSE 0 END) as interests_with_activity');
        }
        $query = $this->addKpiSelect($query, $hasKpis);
        $result = $query->first();
        $total = (int) ($result->leads_totales ?? 0);
        $converted = (int) ($result->convertidos ?? 0);
        $discarded = (int) ($result->descartados ?? 0);
        $calls = (int) ($result->llamadas ?? 0);
        $forms = (int) ($result->formularios ?? 0);

        return [
            'leads_totales' => $total,
            'convertidos' => $converted,
            'conversion_pct' => $this->percentage($converted, $total),
            'descartados' => $discarded,
            'descarte_pct' => $this->percentage($discarded, $total),
            'potenciales' => (int) ($result->potenciales ?? 0),
            ...$this->kpiValues($result, $total, $hasKpis),
            'leads_unassigned' => $hasOwners ? (int) ($result->leads_unassigned ?? 0) : null,
            'activities' => $hasActivity ? (int) ($result->activities ?? 0) : null,
            'interests_with_activity' => $hasActivity ? (int) ($result->interests_with_activity ?? 0) : null,
            'llamadas' => $calls,
            'llamadas_pct' => $this->percentage($calls, $total),
            'formularios' => $forms,
            'formularios_pct' => $this->percentage($forms, $total),
            'unclassified' => (int) ($result->unclassified ?? 0),
        ];
    }

    /** @return list<array<string,int|float|string>> */
    private function groupedBuckets(Builder $rows, string $column, string $output, bool $hasOwners, bool $hasActivity, bool $hasKpis): array
    {
        $query = (clone $rows)->select($column)
            ->selectRaw('COUNT(*) as leads_totales')
            ->selectRaw("SUM(CASE WHEN interest_status = 'Convertido' THEN 1 ELSE 0 END) as convertidos")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Descartado' THEN 1 ELSE 0 END) as descartados")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Potencial' THEN 1 ELSE 0 END) as potenciales")
            ->selectRaw("SUM(CASE WHEN channel = 'Llamada' THEN 1 ELSE 0 END) as llamadas")
            ->selectRaw("SUM(CASE WHEN channel = 'Formulario' THEN 1 ELSE 0 END) as formularios")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Potencial' AND owner_is_technical = 1 THEN 1 ELSE 0 END) as leads_unassigned");
        if ($hasActivity) {
            $query->selectRaw('SUM(COALESCE(activity_summary.activities, 0)) as activities')
                ->selectRaw('SUM(CASE WHEN activity_summary.activities > 0 THEN 1 ELSE 0 END) as interests_with_activity');
        }
        $query = $this->addKpiSelect($query, $hasKpis);

        return $query->groupBy($column)
            ->orderByDesc('leads_totales')
            ->orderBy($column)
            ->get()
            ->map(function (object $row) use ($column, $output, $hasOwners, $hasActivity, $hasKpis): array {
                $total = (int) $row->leads_totales;
                $converted = (int) $row->convertidos;
                $discarded = (int) $row->descartados;
                $calls = (int) $row->llamadas;
                $forms = (int) $row->formularios;

                return [
                    $output => (string) $row->{$column},
                    'leads_totales' => $total,
                    'convertidos' => $converted,
                    'conversion_pct' => $this->percentage($converted, $total),
                    'descartados' => $discarded,
                    'descarte_pct' => $this->percentage($discarded, $total),
                    'potenciales' => (int) $row->potenciales,
                    ...$this->kpiValues($row, $total, $hasKpis),
                    'activities' => $hasActivity ? (int) ($row->activities ?? 0) : null,
                    'interests_with_activity' => $hasActivity ? (int) ($row->interests_with_activity ?? 0) : null,
                    'llamadas' => $calls,
                    'llamadas_pct' => $this->percentage($calls, $total),
                    'formularios' => $forms,
                    'formularios_pct' => $this->percentage($forms, $total),
                    'leads_unassigned' => $hasOwners ? (int) $row->leads_unassigned : null,
                    'leads_unassigned_pct' => $hasOwners ? $this->percentage((int) $row->leads_unassigned, $total) : null,
                ];
            })
            ->all();
    }

    /** @param array{overview:array<string,mixed>,projection_key:string,integrity_revision:int} $snapshot */
    private function assertCurrent(array $snapshot): void
    {
        if (isset($snapshot['scope']) && $snapshot['scope'] !== self::SCOPE) {
            if (isset($snapshot['operational_month'])) {
                $this->operationalReader->assertCurrent($snapshot['operational_month'],
                    $snapshot['integrity_revision'], $snapshot['projection_key']);
                $this->operationalReader->assertActivityPointer($snapshot['operational_month'],
                    $snapshot['activity_pointer_id'] ?? null);

                return;
            }
            $this->monthlyReader->assertCurrent($snapshot['recovery_id'],
                $snapshot['integrity_revision'], $snapshot['projection_key']);

            return;
        }
        $this->reader->assertDashboardProjectionCurrent($snapshot['integrity_revision'], $snapshot['projection_key']);
    }

    private function hasActivity(array $snapshot): bool
    {
        return isset($snapshot['operational_month'], $snapshot['activity_run_id']);
    }

    private function hasKpis(array $snapshot): bool
    {
        return isset($snapshot['operational_month'], $snapshot['activity_run_id'], $snapshot['kpi_projection_id']);
    }

    private function addKpiSelect(Builder $query, bool $hasKpis): Builder
    {
        if (! $hasKpis) {
            return $query;
        }

        return $query->selectRaw('COUNT(operational_kpi.interest_key) as kpi_rows')
            ->selectRaw('SUM(CASE WHEN operational_kpi.managed = 1 THEN 1 ELSE 0 END) as managed_count')
            ->selectRaw('SUM(CASE WHEN operational_kpi.managed IS NULL THEN 1 ELSE 0 END) as managed_unknown')
            ->selectRaw('SUM(CASE WHEN operational_kpi.potential_unworked = 1 THEN 1 ELSE 0 END) as unworked_count')
            ->selectRaw('SUM(CASE WHEN operational_kpi.potential_unworked IS NULL THEN 1 ELSE 0 END) as unworked_unknown')
            ->selectRaw('SUM(CASE WHEN operational_kpi.without_eligible_commercial = 1 THEN 1 ELSE 0 END) as without_eligible_count')
            ->selectRaw('SUM(CASE WHEN operational_kpi.without_commercial_delegation = 1 THEN 1 ELSE 0 END) as without_delegation_count');
    }

    private function kpiValues(?object $row, int $total, bool $hasKpis): array
    {
        $complete = $hasKpis && (int) ($row->kpi_rows ?? -1) === $total;
        $managed = $complete && (int) ($row->managed_unknown ?? -1) === 0
            ? (int) ($row->managed_count ?? 0) : null;
        $unworked = $complete && (int) ($row->unworked_unknown ?? -1) === 0
            ? (int) ($row->unworked_count ?? 0) : null;

        return [
            'potenciales_sin_trabajar' => $unworked,
            'gestionados' => $managed,
            'gestionados_pct' => $managed === null ? null : $this->percentage($managed, $total),
            'without_eligible_commercial' => $complete ? (int) ($row->without_eligible_count ?? 0) : null,
            'without_commercial_delegation' => $complete ? (int) ($row->without_delegation_count ?? 0) : null,
        ];
    }

    private function percentage(int $value, int $total): float
    {
        return $total === 0 ? 0.0 : round(($value / $total) * 100, 2);
    }

    private function filterValue(string $parameter, string $value): string
    {
        return $parameter === 'lead_type' && $value === 'Tasacion' ? 'Tasación' : $value;
    }

    private function hasOwners(array $snapshot): bool
    {
        return ($snapshot['overview']['projection_contract'] ?? null) === 'observed_owners_v1';
    }

    /** @return array<string, string> */
    private function ownerLabels(array $snapshot): array
    {
        $projectionKey = (string) $snapshot['projection_key'];
        if (array_key_exists($projectionKey, $this->ownerLabelsByProjection)) {
            return $this->ownerLabelsByProjection[$projectionKey];
        }

        try {
            return $this->ownerLabelsByProjection[$projectionKey] = DB::table('salesforce_interest_october_provisional_owners')
                ->where('projection_key', $snapshot['projection_key'])
                ->get(['owner_key', 'name_ciphertext'])
                ->mapWithKeys(fn (object $row): array => [
                    $row->owner_key => $row->name_ciphertext === null ? 'Sin propietario observado' : Crypt::decryptString($row->name_ciphertext),
                ])->all();
        } catch (\Throwable) {
            throw new ProvisionalInterestSourceUnavailable;
        }
    }

    /** @param array<string, string> $labels @return list<string> */
    private function technicalOwnerKeys(array $labels): array
    {
        return collect($labels)
            ->filter(fn (string $name): bool => InterestTechnicalOwnerClassifier::isTechnical(null, $name))
            ->keys()->values()->all();
    }

    /** @param array<string,string>|null $labels @return array<string,array{delegation:string,group:string,zone:?string,team:string}> */
    private function observedDelegations(array $snapshot, ?Request $request = null, ?array $labels = null): array
    {
        $cacheKey = $this->ownerScopeCacheKey($snapshot, $request);
        if (array_key_exists($cacheKey, $this->observedDelegationsByScope)) {
            return $this->observedDelegationsByScope[$cacheKey];
        }

        $labels ??= $this->ownerLabels($snapshot);
        $referenceDate = CarbonImmutable::parse($snapshot['overview']['period']['end_utc'], 'UTC')->subSecond();

        return $this->observedDelegationsByScope[$cacheKey] = $this->observedDelegations
            ->resolveOwnerLabels($labels, $referenceDate);
    }

    /** @param array<string,array{delegation:string,group:string,zone:?string,team:string}> $assignments @return array{sql:string,bindings:list<string>} */
    private function effectiveColumnExpression(string $column, array $assignments): array
    {
        $table = 'salesforce_interest_october_provisional_projection_rows';
        $bindings = [];
        $cases = [];
        foreach ($assignments as $ownerKey => $assignment) {
            $value = $assignment[$column === 'commercial_delegation' ? 'delegation' : 'zone'] ?? null;
            if ($value === null) {
                continue;
            }

            $cases[] = 'WHEN '.$table.'.owner_key = ? THEN ?';
            $bindings[] = (string) $ownerKey;
            $bindings[] = (string) $value;
        }

        if ($cases === []) {
            return ['sql' => $table.'.'.$column, 'bindings' => []];
        }

        return [
            'sql' => 'CASE '.implode(' ', $cases).' ELSE '.$table.'.'.$column.' END',
            'bindings' => $bindings,
        ];
    }

    /** @return list<array{id:string,name:string}> */
    private function ownerFilterOptions(array $snapshot, Request $request): array
    {
        try {
            $labels = $this->ownerLabels($snapshot);
            $knownOwnerKeys = collect(array_keys($labels))
                ->filter(fn (mixed $ownerKey): bool => filled($ownerKey) && (string) $ownerKey !== 'missing')
                ->values();
            if ($knownOwnerKeys->isEmpty()) {
                $this->technicalOwnerKeysByScope[$this->ownerScopeCacheKey($snapshot, $request)] = [];

                return [];
            }
            $ownerKeys = $this->projectionRows($snapshot, $request)
                ->where('owner_is_technical', false)
                ->whereNotNull('owner_key')
                ->where('owner_key', '<>', 'missing')
                ->distinct()
                ->pluck('owner_key');

            $technicalOwnerKeys = [];
            $options = $ownerKeys->map(function (mixed $ownerKey) use ($labels, &$technicalOwnerKeys): ?array {
                $ownerKey = (string) $ownerKey;
                $name = $labels[$ownerKey] ?? 'Sin propietario observado';

                if (InterestTechnicalOwnerClassifier::isTechnical(null, $name)) {
                    $technicalOwnerKeys[] = $ownerKey;

                    return null;
                }

                return ['id' => $ownerKey, 'name' => $name ?: 'Comercial sin nombre'];
            })->filter()->values()->all();
            $this->technicalOwnerKeysByScope[$this->ownerScopeCacheKey($snapshot, $request)] = array_values(array_unique($technicalOwnerKeys));
        } catch (\Throwable) {
            throw new ProvisionalInterestSourceUnavailable;
        }
        usort($options, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $options;
    }

    /** @return list<string> */
    private function projectionLabels(array $snapshot, string $column, ?Request $request = null): array
    {
        if (in_array($column, ['commercial_delegation', 'commercial_zone'], true)) {
            $rows = $this->projectionRows($snapshot, $request)
                ->where('owner_is_technical', false)
                ->whereNotNull('owner_key')
                ->where('owner_key', '<>', 'missing');
            $technicalOwnerKeys = $this->technicalOwnerKeysByScope[$this->ownerScopeCacheKey($snapshot, $request)] ?? [];
            if ($technicalOwnerKeys !== []) {
                $rows->whereNotIn('owner_key', $technicalOwnerKeys);
            }

            $observedDelegations = $this->observedDelegations($snapshot, $request);
            if ($observedDelegations !== []) {
                $expression = $this->effectiveColumnExpression($column, $observedDelegations);
                $rows->whereRaw($expression['sql'].' IS NOT NULL AND '.$expression['sql'].' <> \'\'', [
                    ...$expression['bindings'],
                    ...$expression['bindings'],
                ]);
            }

            if ($column === 'commercial_delegation') {
                if ($observedDelegations !== []) {
                    $expression = $this->effectiveColumnExpression($column, $observedDelegations);
                    $rows->where(function (Builder $query) use ($expression): void {
                        $query->whereRaw($expression['sql'].' IS NULL', $expression['bindings'])
                            ->orWhereRaw($expression['sql'].' <> ?', [...$expression['bindings'], 'Asignación no acreditada']);
                    });
                } else {
                    $rows->where(function (Builder $query): void {
                        $query->whereNull('commercial_delegation')
                            ->orWhere('commercial_delegation', '<>', 'Asignación no acreditada');
                    });
                }
            }

            if ($observedDelegations !== []) {
                $expression = $this->effectiveColumnExpression($column, $observedDelegations);

                return $rows->selectRaw($expression['sql'].' as effective_label', $expression['bindings'])
                    ->distinct()->orderByRaw($expression['sql'], $expression['bindings'])->pluck('effective_label')->all();
            }

            return $rows->whereNotNull($column)->where($column, '<>', '')
                ->distinct()->orderBy($column)->pluck($column)->all();
        }

        $rows = $this->projectionRows($snapshot, $request);

        return $rows->whereNotNull($column)->where($column, '<>', '')
            ->distinct()->orderBy($column)->pluck($column)->all();
    }

    private function ownerScopeCacheKey(array $snapshot, ?Request $request): string
    {
        return $snapshot['projection_key'].'|'.(
            $request !== null && ReportUserAccess::isCommercial($request)
                ? (ReportUserAccess::interestOwnerKey($request) ?? '__missing__')
                : '*'
        );
    }

    private function hasIdentifiableOwners(array $snapshot): bool
    {
        try {
            return DB::table('salesforce_interest_october_provisional_projection_rows as row')
                ->join('salesforce_interest_october_provisional_owners as owner', function ($join): void {
                    $join->on('owner.projection_key', '=', 'row.projection_key')
                        ->on('owner.owner_key', '=', 'row.owner_key');
                })
                ->where('row.scope', $snapshot['scope'] ?? self::SCOPE)
                ->where('row.integrity_revision', $snapshot['integrity_revision'])
                ->where('row.projection_key', $snapshot['projection_key'])
                ->whereNotNull('row.owner_key')
                ->where('row.owner_key', '<>', 'missing')
                ->whereNotNull('owner.name_ciphertext')
                ->exists();
        } catch (\Throwable) {
            throw new ProvisionalInterestSourceUnavailable;
        }
    }

    private function projectionRows(array $snapshot, ?Request $request = null): Builder
    {
        $rows = DB::table('salesforce_interest_october_provisional_projection_rows')
            ->where('scope', $snapshot['scope'] ?? self::SCOPE)
            ->where('integrity_revision', $snapshot['integrity_revision'])
            ->where('projection_key', $snapshot['projection_key']);

        if ($request !== null && ReportUserAccess::isCommercial($request)) {
            $rows->where('owner_key', ReportUserAccess::interestOwnerKey($request) ?? '__missing__');
        }

        return $rows;
    }

    /** @return list<array<string, int|float|string|null>> */
    /** @param array<string,array{delegation:string,group:string,zone:?string,team:string}> $assignments */
    private function groupedCommercialBuckets(Builder $rows, string $column, string $output, bool $hasKpis, array $assignments = []): array
    {
        $groupColumns = $column === 'commercial_delegation' ? ['commercial_delegation', 'commercial_zone'] : ['commercial_zone'];
        $expressions = collect($groupColumns)->mapWithKeys(fn (string $groupColumn): array => [
            $groupColumn => $this->effectiveColumnExpression($groupColumn, $assignments),
        ])->all();

        $query = (clone $rows)->select([])
            ->selectRaw($expressions[$groupColumns[0]]['sql'].' as '.$groupColumns[0], $expressions[$groupColumns[0]]['bindings'])
            ->when(count($groupColumns) > 1, fn (Builder $query): Builder => $query->selectRaw($expressions[$groupColumns[1]]['sql'].' as '.$groupColumns[1], $expressions[$groupColumns[1]]['bindings']))
            ->selectRaw('COUNT(*) as leads_totales')
            ->selectRaw("SUM(CASE WHEN interest_status = 'Convertido' THEN 1 ELSE 0 END) as convertidos")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Descartado' THEN 1 ELSE 0 END) as descartados")
            ->selectRaw("SUM(CASE WHEN interest_status = 'Potencial' THEN 1 ELSE 0 END) as potenciales");

        $query = $this->addKpiSelect($query, $hasKpis);
        foreach ($groupColumns as $groupColumn) {
            $query->groupByRaw($expressions[$groupColumn]['sql'], $expressions[$groupColumn]['bindings']);
        }
        if ($column === 'commercial_delegation' && $assignments !== []) {
            // MariaDB strict mode requires the base column used by the ELSE
            // branch to be grouped as well. Duplicate effective buckets are
            // merged below so an observed assignment remains one bucket.
            $query->groupBy('salesforce_interest_october_provisional_projection_rows.owner_key')
                ->groupBy('salesforce_interest_october_provisional_projection_rows.commercial_delegation');
        }

        $rows = $query->orderByDesc('leads_totales')->get();
        if ($column === 'commercial_delegation' && $assignments !== []) {
            $numericColumns = [
                'leads_totales', 'convertidos', 'descartados', 'potenciales', 'kpi_rows',
                'managed_count', 'managed_unknown', 'unworked_count', 'unworked_unknown',
                'without_eligible_count', 'without_delegation_count',
            ];
            $rows = $rows->groupBy(fn (object $row): string => serialize([
                (string) $row->{$column},
                (string) $row->commercial_zone,
            ]))->map(function ($bucket) use ($numericColumns): object {
                $row = clone $bucket->first();
                foreach ($numericColumns as $numericColumn) {
                    if (isset($row->{$numericColumn})) {
                        $row->{$numericColumn} = $bucket->sum(fn (object $item): int => (int) ($item->{$numericColumn} ?? 0));
                    }
                }

                return $row;
            })->values();
        }

        return $rows
            ->map(function (object $row) use ($column, $output, $hasKpis): array {
                $total = (int) $row->leads_totales;
                $converted = (int) $row->convertidos;
                $discarded = (int) $row->descartados;

                return [
                    $output => (string) $row->{$column},
                    'zone' => (string) $row->commercial_zone,
                    'leads_totales' => $total,
                    'convertidos' => $converted,
                    'conversion_pct' => $this->percentage($converted, $total),
                    'descartados' => $discarded,
                    'descarte_pct' => $this->percentage($discarded, $total),
                    'potenciales' => (int) $row->potenciales,
                    ...$this->kpiValues($row, $total, $hasKpis),
                ];
            })->all();
    }

    /** @param array<int, array<string, mixed>> $rows @return list<string> */
    private function labels(array $rows, string $key): array
    {
        return collect($rows)->pluck($key)->filter(fn (mixed $value): bool => is_string($value))->values()->all();
    }
}
