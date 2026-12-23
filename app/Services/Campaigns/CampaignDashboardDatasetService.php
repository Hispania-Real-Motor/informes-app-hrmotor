<?php

namespace App\Services\Campaigns;

use App\Models\CampaignAttribution;
use App\Models\CampaignOperationalClassification;
use App\Models\CampaignPlatformDailyMetric;
use App\Models\SalesforceOpportunity;
use App\Services\Reports\Leads\InterestDatasetUnavailable;
use App\Services\Reports\Leads\LeadRecordTypeNormalizer;
use App\Services\Reports\Leads\OperationalInterestSourceReader;
use App\Services\Reports\MonthlyOperationalPeriod;
use App\Services\Reports\ReservationsSales\OpportunityInterestAttributionService;
use App\Services\Salesforce\InterestGenerationReader;
use App\Support\ReportUserAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CampaignDashboardDatasetService
{
    private const CACHE_TTL_MINUTES = 10;

    private const REPORT_TIMEZONE = 'Europe/Madrid';

    public function __construct(
        private readonly CampaignValueNormalizer $normalizer,
        private readonly CampaignPerformanceClassifier $classifier,
        private readonly CampaignSaleAmountResolver $saleAmountResolver,
        private readonly CampaignTypeResolver $campaignTypeResolver,
        private readonly LeadRecordTypeNormalizer $leadRecordTypeNormalizer,
        private readonly CampaignInvestmentClosureService $investmentClosures,
        private readonly OpportunityInterestAttributionService $opportunityInterestAttribution,
    ) {}

    public function summary(Request $request): array
    {
        if ($request->query('source') === 'operational') {
            return $this->operationalPayload($request)['summary'];
        }
        $includeDiagnostics = ReportUserAccess::isAdmin($request) && $request->boolean('include_diagnostics', true);
        try {
            $payload = $this->payload($request, $includeDiagnostics, true);
        } catch (InterestDatasetUnavailable) {
            $operational = $this->automaticOperationalPayload($request);
            if ($operational !== null) {
                return $operational['summary'];
            }

            return $this->platformOnlySummary($request);
        }
        $summary = $payload['summary'];
        $summary['campaigns'] = app(CampaignCurrentStatusService::class)->decorate($this->campaignEntityRows($payload['campaigns']));
        $summary['rankings'] = $payload['rankings'];

        if (! ReportUserAccess::isAdmin($request)) {
            $summary['warnings'] = $summary['public_warnings'] ?? [];
            unset($summary['diagnostics']);
        } elseif (! $includeDiagnostics) {
            unset($summary['diagnostics']);
        } else {
            // Operational evidence must not inherit the economic dataset cache lifetime.
            $summary['diagnostics'] = array_merge($summary['diagnostics'] ?? [], $this->campaignSyncOperations());
        }

        return $summary;
    }

    public function campaignRows(Request $request): array
    {
        if ($request->query('source') === 'operational') {
            $campaigns = $this->operationalPayload($request)['campaigns'];

            return ['ok' => true, 'items' => $campaigns, 'total' => count($campaigns)];
        }
        try {
            $payload = $this->payload($request, false, false);
        } catch (InterestDatasetUnavailable) {
            $operational = $this->automaticOperationalPayload($request);
            if ($operational !== null) {
                return ['ok' => true, 'items' => $operational['campaigns'], 'total' => count($operational['campaigns'])];
            }

            $summary = $this->platformOnlySummary($request);

            return [
                'ok' => $summary['ok'],
                'availability' => $summary['availability'],
                'items' => $summary['campaigns'],
                'total' => count($summary['campaigns']),
            ];
        }
        $campaigns = $this->campaignEntityRows($payload['campaigns']);

        return [
            'ok' => true,
            'items' => app(CampaignCurrentStatusService::class)->decorate($campaigns),
            'total' => count($campaigns),
        ];
    }

    public function rankings(Request $request): array
    {
        if ($request->query('source') === 'operational') {
            return ['ok' => true, 'rankings' => $this->operationalPayload($request)['rankings']];
        }
        try {
            $rankings = $this->payload($request, false, false)['rankings'];
        } catch (InterestDatasetUnavailable) {
            $operational = $this->automaticOperationalPayload($request);
            if ($operational !== null) {
                return ['ok' => true, 'rankings' => $operational['rankings']];
            }

            $summary = $this->platformOnlySummary($request);

            return [
                'ok' => $summary['ok'],
                'availability' => $summary['availability'],
                'rankings' => $summary['rankings'],
            ];
        }

        return [
            'ok' => true,
            'rankings' => $rankings,
        ];
    }

    /**
     * Return only the monthly platform investment used by the executive
     * summary. It deliberately keeps campaign status empty so paused and
     * finalized campaigns remain part of the economic universe, while the
     * economic evidence layer still prevents live/closed double counting.
     *
     * @return array{period:array<string,mixed>,platforms:array<string,array<string,mixed>>,availability:array<string,mixed>}
     */
    public function monthlyPlatformInvestment(string $startDate, string $endDate): array
    {
        $request = Request::create('/informes/campanas', 'GET', [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'campaign_status' => '',
            'context' => 'all',
        ]);
        $filters = $this->filters($request);
        $filters['campaign_status'] = '';
        $period = $this->period($filters);
        $evidence = $this->economicEvidence($period, $filters);
        $availability = $this->platformAvailability($evidence, $filters);
        $rows = $this->metricRows($filters, $evidence);

        $platforms = [];
        foreach (['google_ads', 'meta'] as $platform) {
            $state = $availability['platforms'][$platform] ?? [
                'status' => 'blocked',
                'reason' => 'No existe evidencia de sincronización para esta plataforma.',
                'synced_at' => null,
                'run_id' => null,
                'evidence' => null,
            ];
            $available = ($state['status'] ?? null) === 'available';
            $platformRows = array_filter($rows, static fn (array $row): bool => ($row['platform'] ?? null) === $platform);

            $platforms[$platform] = [
                'value' => $available ? round((float) array_sum(array_map(
                    static fn (array $row): float => (float) ($row['spend'] ?? 0),
                    $platformRows,
                )), 2) : null,
                'available' => $available,
                'reason' => $available ? null : ($state['reason'] ?? 'Fuente no disponible.'),
                'synced_at' => $state['synced_at'] ?? null,
                'evidence' => $state['evidence'] ?? null,
                'currency' => $available ? 'EUR' : null,
            ];
        }

        return [
            'period' => ['start' => $period['start'], 'end' => $period['end']],
            'platforms' => $platforms,
            'availability' => $availability,
        ];
    }

    public function exportRows(Request $request): array
    {
        if ($request->query('source') === 'operational') {
            return $this->operationalPayload($request)['campaigns'];
        }

        try {
            $campaigns = $this->payload($request, false, false)['campaigns'];
        } catch (InterestDatasetUnavailable) {
            $operational = $this->automaticOperationalPayload($request);
            if ($operational !== null
                && (($operational['summary']['availability']['mode'] ?? null) === 'operational_provisional')) {
                return $operational['campaigns'];
            }

            throw new InterestDatasetUnavailable('No existe una fuente de Interests disponible para la exportación.');
        }

        return array_map(function (array $row): array {
            unset($row['current_status']);

            return $row;
        }, $this->campaignEntityRows($campaigns));
    }

    public function attributionAuditRows(Request $request): array
    {
        if ($request->query('source') === 'operational') {
            // Individual provisional identities and decrypted UTM never enter the audit response.
            return array_map(static fn (array $row): array => [
                'platform' => $row['platform'], 'campaign_id' => $row['campaign_id'],
                'account_id' => $row['account_id'] ?? null,
                'resolved_campaign_name' => $row['campaign_name'],
                'interests_count' => $row['leads_salesforce'],
                'opportunities_count' => $row['opportunities'],
                'source_type' => 'operational_provisional',
            ], $this->operationalPayload($request)['campaigns']);
        }
        $this->assertCertifiedInterestDataset();
        $filters = $this->filters($request);
        $period = $this->period($filters);
        $query = DB::table('campaign_lead_attributions as cla')
            ->leftJoinSub($this->canonicalCampaignAttributionSubquery(), 'ca', function ($join): void {
                $join->on('ca.interest_id', '=', 'cla.interest_id')
                    ->on('ca.platform', '=', 'cla.platform');
            })
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at']);

        $this->applyLeadAttributionFilters($query, $filters, 'cla');
        $this->applyBusinessScopeFilter($query, $filters, 'cla', 'ca');
        $this->applyCampaignContextFilter($query, $filters, 'cla');

        $rows = $query
            ->select([
                'cla.id as attribution_id',
                'cla.interest_id',
                'cla.interest_functional_created_at',
                'cla.campaign_name as resolved_campaign_name',
                'cla.campaign_id as resolved_campaign_id',
                'cla.source_campaign_name as raw_campaign_name',
                'cla.campaign_acquired',
                'cla.platform',
                DB::raw((($filters['business_scope_explicit'] ?? false)
                    ? 'COALESCE(cla.account_id, ca.account_id)'
                    : 'NULL').' as account_id'),
                'cla.campaign_type',
                'cla.acquired_id',
                'cla.content_acquired',
                'cla.attribution_method as row_attribution_method',
                'cla.attribution_confidence as row_attribution_confidence',
                'cla.match_status as row_match_status',
                'cla.campaign_source_type as row_campaign_source_type',
                'cla.matched_source_field',
                'cla.matched_source_value',
                'cla.matched_platform_field',
                'cla.matched_platform_value',
                'cla.match_candidate_count',
                'cla.attribution_candidates',
                'cla.first_touch_at',
                'cla.is_ambiguous',
                'cla.attribution_rule_version',
                'cla.opportunity_id',
                'cla.created_at as attribution_built_at',
                'cla.updated_at as attribution_updated_at',
                'ca.attribution_method as lead_attribution_method',
                'ca.attribution_confidence as lead_attribution_confidence',
                'ca.match_status as lead_match_status',
                'ca.campaign_source_type as lead_campaign_source_type',
                'cla.interest_type',
                'cla.interest_source',
                'cla.interest_original_source',
                'cla.interest_medium',
                'cla.interest_channel',
                'cla.interest_utm_term',
                'cla.interest_status',
                'cla.interest_origin_delegation',
                'cla.interest_origin_zone',
                'cla.interest_owner_id',
                'cla.interest_owner_name',
                'cla.interest_is_deleted',
                'cla.interest_sync_run_id',
                'cla.interest_sync_cutoff_at',
                'cla.opportunity_relationship_status',
            ])
            ->orderBy('cla.interest_id')
            ->orderBy('cla.id')
            ->get()
            ->map(function (object $row): array {
                $method = $row->row_attribution_method ?: $row->lead_attribution_method;
                $matchValue = $row->acquired_id ?: $row->content_acquired;

                return [
                    'attribution_id' => (int) $row->attribution_id,
                    'interest_id' => $row->interest_id,
                    'resolved_campaign_name' => $row->resolved_campaign_name,
                    'raw_campaign_name' => $row->raw_campaign_name ?: $row->campaign_acquired,
                    'platform' => $row->platform,
                    'account_id' => $row->account_id,
                    'ad_id' => $method === 'ad_id_match' ? $matchValue : null,
                    'adset_or_adgroup_id' => $method === 'adset_or_adgroup_id_match' ? $matchValue : null,
                    'campaign_id' => $row->resolved_campaign_id,
                    'raw_acquired_id' => $row->acquired_id,
                    'raw_content_id' => $row->content_acquired,
                    'match_type' => $method,
                    'match_confidence' => $row->row_attribution_confidence ?: $row->lead_attribution_confidence,
                    'match_status' => $row->row_match_status ?: $row->lead_match_status,
                    'matched_source_field' => $row->matched_source_field,
                    'matched_source_value' => $row->matched_source_value,
                    'matched_platform_field' => $row->matched_platform_field,
                    'matched_platform_value' => $row->matched_platform_value,
                    'match_candidate_count' => (int) $row->match_candidate_count,
                    'attribution_candidates' => $this->decodeJsonList($row->attribution_candidates),
                    'first_touch_at' => $row->first_touch_at,
                    'is_ambiguous' => (bool) $row->is_ambiguous,
                    'attribution_rule_version' => $row->attribution_rule_version,
                    'campaign_source_type' => $row->row_campaign_source_type ?: $row->lead_campaign_source_type,
                    'exclusion_reason' => ($row->row_campaign_source_type ?: $row->lead_campaign_source_type) === 'excluded_campaign'
                        ? ($row->row_match_status ?: $row->lead_match_status)
                        : null,
                    'exclusion_match_type' => ($row->row_campaign_source_type ?: $row->lead_campaign_source_type) === 'excluded_campaign'
                        ? 'exact_name'
                        : null,
                    'exclusion_match_value' => ($row->row_campaign_source_type ?: $row->lead_campaign_source_type) === 'excluded_campaign'
                        ? ($row->matched_source_value ?: $row->raw_campaign_name ?: $row->campaign_acquired)
                        : null,
                    'campaign_type' => $row->campaign_type,
                    'interest_type' => $row->interest_type,
                    'interest_source' => $row->interest_source,
                    'interest_original_source' => $row->interest_original_source,
                    'interest_medium' => $row->interest_medium,
                    'interest_channel' => $row->interest_channel,
                    'interest_utm_term' => $row->interest_utm_term,
                    'interest_status' => $row->interest_status,
                    'interest_origin_delegation' => $row->interest_origin_delegation,
                    'interest_origin_zone' => $row->interest_origin_zone,
                    'interest_owner_id' => $row->interest_owner_id,
                    'interest_owner_name' => $row->interest_owner_name,
                    'interest_functional_created_at' => $row->interest_functional_created_at,
                    'opportunity_id' => $row->opportunity_id,
                    'attribution_built_at' => $row->attribution_built_at,
                    'attribution_updated_at' => $row->attribution_updated_at,
                    'interest_is_deleted' => (bool) $row->interest_is_deleted,
                    'interest_sync_run_id' => $row->interest_sync_run_id,
                    'interest_sync_cutoff_at' => $row->interest_sync_cutoff_at,
                    'opportunity_relationship_status' => $row->opportunity_relationship_status,
                ];
            })
            ->values()
            ->all();

        $campaignCounts = collect($rows)
            ->groupBy('interest_id')
            ->map(fn (Collection $leadRows): int => $leadRows
                ->map(fn (array $row): string => implode('|', [
                    $row['platform'],
                    $row['campaign_id'],
                    $row['resolved_campaign_name'],
                ]))
                ->unique()
                ->count());

        return array_map(function (array $row) use ($campaignCounts): array {
            $row['campaigns_for_interest'] = (int) $campaignCounts->get($row['interest_id'], 1);
            $row['overlaps_another_campaign'] = $row['campaigns_for_interest'] > 1;

            return $row;
        }, $rows);
    }

    public function kpiAudit(Request $request): array
    {
        if ($request->query('source') === 'operational') {
            $payload = $this->operationalPayload($request);

            return ['ok' => false, 'items' => [], 'metric' => null,
                'availability' => $payload['summary']['availability'],
                'reason' => 'La auditoría individual provisional no está autorizada para publicación.'];
        }
        $this->assertCertifiedInterestDataset();
        $filters = $this->filters($request);
        $period = $this->period($filters);
        $metric = $this->resolveAuditMetric($request->string('metric')->toString(), $filters['context']);

        return Cache::remember(
            'campaign-dashboard-kpi-audit-v2:'.md5(json_encode([
                'filters' => $filters,
                'period' => $period,
                'metric' => $metric,
                'version' => $this->dataVersion(),
            ])),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn () => $this->buildKpiAuditPayload($filters, $period, $metric)
        );
    }

    public function exportKpiAuditRows(Request $request): array
    {
        return $this->kpiAudit($request)['items'] ?? [];
    }

    public function payload(Request $request, bool $includeDiagnostics = true, bool $includeFilters = true): array
    {
        $filters = $this->filters($request);
        $period = $this->period($filters);

        return Cache::remember(
            'campaign-dashboard-v8:'.md5(json_encode([
                'filters' => $filters,
                'period' => $period,
                'include_diagnostics' => $includeDiagnostics,
                'include_filters' => $includeFilters,
                'version' => $this->dataVersion(),
            ])),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn () => $this->buildPayload($filters, $period, $includeDiagnostics, $includeFilters)
        );
    }

    /**
     * Return only platform-native data when the certified Interest generation is unavailable.
     *
     * This path intentionally never reads attribution or Opportunity materializations: their
     * lineage is tied to Interests and showing their stored values would imply certification.
     *
     * @return array<string, mixed>
     */
    private function platformOnlySummary(Request $request): array
    {
        [$filters, $blockedFilters] = $this->platformOnlyFilters($this->filters($request));
        $period = $this->period($filters);
        $economicEvidence = $this->economicEvidence($period, $filters);
        $availability = $this->platformAvailability($economicEvidence, $filters);
        $rows = $this->availablePlatformRows($this->metricRows($filters, $economicEvidence), $availability);
        $rows = $this->applyOperationalClassifications($this->mergeRows($rows, [], $filters));
        $rows = $this->mainCampaignRows($rows, $filters);
        $rows = array_map(fn (array $row): array => $this->withoutInterestDependentMetrics($row), $rows);
        $campaigns = app(CampaignCurrentStatusService::class)->decorate($this->campaignEntityRows($rows));
        $totals = $this->platformOnlyTotals($rows);

        $availability['mode'] = 'platform_independent_only';
        $availability['interest_dependent'] = [
            'status' => 'blocked',
            'reason' => 'No existe una generación certificada de Interests publicada.',
        ];
        $availability['opportunity_dependent'] = [
            'status' => 'blocked',
            'reason' => 'Las Opportunities se muestran únicamente junto a una atribución certificada de Interests.',
        ];
        $availability['attribution'] = [
            'status' => 'blocked',
            'reason' => 'La atribución y las conversiones requieren la generación certificada de Interests.',
        ];

        $warnings = [
            'Modo de recuperación: se muestran exclusivamente métricas nativas de plataforma con cobertura verificada. Interests, Opportunities, atribución y conversiones atribuidas permanecen bloqueados hasta publicar una generación certificada.',
        ];
        foreach ($availability['platforms'] as $platform => $state) {
            if ($state['status'] !== 'available') {
                $warnings[] = sprintf('Las métricas de %s están bloqueadas: %s', $platform, $state['reason']);
            }
        }
        if ($blockedFilters !== []) {
            $warnings[] = 'Se han ignorado filtros dependientes de Interests: '.implode(', ', $blockedFilters).'.';
        }

        return [
            'ok' => $campaigns !== [],
            'business_scope' => $filters['business_scope'],
            'business_scope_label' => CampaignBusinessScope::label($filters['business_scope']),
            'selected_context' => $filters['context'],
            'selected_context_label' => $this->contextLabel($filters['context']),
            'period_mode' => 'platform_independent_only',
            'periodo_actual' => ['inicio' => $period['start'], 'fin' => $period['end']],
            'datos_actualizados' => $availability['latest_synced_at'],
            'salesforce_interests_synced_at' => null,
            'salesforce_leads_synced_at' => null,
            'meta_synced_at' => $availability['platforms']['meta']['synced_at'],
            'google_synced_at' => $availability['platforms']['google_ads']['synced_at'],
            'attribution_built_at' => null,
            'dataset_generated_at' => CarbonImmutable::now(self::REPORT_TIMEZONE)->toDateTimeString(),
            'dataset_cutoff_at' => $availability['latest_synced_at'],
            'dataset_freshness_reason' => 'Solo cobertura de plataformas verificadas; dependencias de Interests bloqueadas.',
            'dataset_timezone' => self::REPORT_TIMEZONE,
            'availability' => $availability,
            'kpis' => $totals,
            'warnings' => $warnings,
            'public_warnings' => $warnings,
            'charts' => [
                'monthly_evolution' => [],
                'daily_evolution' => [],
                'daily_reservations_sales' => [],
                'funnel' => [],
                'platforms' => $this->platformOnlyBars($rows),
            ],
            'daily_investment_leads' => [],
            'daily_results' => [],
            'platform_comparison' => $this->platformOnlyBars($rows),
            'review_campaigns' => [],
            'source_reconciliation' => [],
            'diagnostics' => [],
            'filters' => array_merge($this->platformOnlyFilterOptions($filters['business_scope']), [
                'selected_business_scope' => $filters['business_scope'],
            ]),
            'campaigns' => $campaigns,
            'rankings' => $this->platformOnlyRankings($campaigns),
            'investment_closure' => $this->investmentClosures->status($period['start']),
        ];
    }

    /** Economic evidence for a pinned operational month; never invokes the official Interest reader. */
    public function operationalEconomicContext(string $month, string $endDate, string $businessScope = CampaignBusinessScope::CONSOLIDATED): array
    {
        $businessScope = CampaignBusinessScope::normalize($businessScope);
        $request = Request::create('/informes/campanas', 'GET', [
            'start_date' => $month.'-01', 'end_date' => $endDate, 'campaign_status' => '', 'business_scope' => $businessScope,
        ]);
        $filters = $this->filters($request);
        $period = $this->period($filters);
        $evidence = $this->economicEvidence($period, $filters);
        $summary = $this->platformOnlySummary($request);
        $closure = DB::table('campaign_investment_closures')->where('month', $month.'-01')
            ->first(['id', 'status', 'snapshot_version']);
        if ($closure?->status === 'closed') {
            $snapshot = DB::table('campaign_investment_closure_snapshots')
                ->where('closure_id', $closure->id)->where('version', $closure->snapshot_version)
                ->first(['id', 'source_cutoff_at', 'rule_version']);
            $fingerprintInput = [$month, $endDate, $closure, $snapshot, $evidence['snapshot_rows']];
        } else {
            $economicRows = array_map(static fn (array $row): array => array_intersect_key($row, array_flip([
                'platform', 'account_id', 'campaign_id', 'campaign_name', 'spend', 'impressions', 'clicks',
                'platform_leads', 'platform_conversions',
            ])), $summary['campaigns']);
            usort($economicRows, static fn (array $a, array $b): int => strcmp(json_encode($a), json_encode($b)));
            $fingerprintInput = [
                $month,
                $endDate,
                null,
                $this->economicAvailabilityFingerprint($summary['availability']),
                $economicRows,
            ];
        }
        $fingerprint = hash('sha256', json_encode($fingerprintInput, JSON_THROW_ON_ERROR));

        return [
            'month' => $month,
            'end_date' => $endDate,
            'closure_status' => $closure?->status ?? 'open',
            'closure_version' => $closure?->snapshot_version,
            'snapshot_rows' => $evidence['snapshot_rows'],
            'availability' => $summary['availability'],
            'fingerprint' => $fingerprint,
            'summary' => $summary,
        ];
    }

    /**
     * Keep only effective coverage in the monthly economic fingerprint.
     * Run IDs, timestamps and diagnostic messages are operational metadata and
     * must not invalidate an unchanged month.
     *
     * @return array<string, mixed>
     */
    private function economicAvailabilityFingerprint(array $availability): array
    {
        $platforms = [];
        foreach (($availability['platforms'] ?? []) as $platform => $state) {
            if (! is_array($state)) {
                continue;
            }

            $availableByMonth = [];
            foreach (($state['available_accounts_by_month'] ?? []) as $month => $accounts) {
                $availableByMonth[(string) $month] = $this->sortedFingerprintValues($accounts);
            }
            ksort($availableByMonth);

            $coverageByMonth = [];
            foreach (($state['coverage_by_month'] ?? []) as $month => $accounts) {
                $coverageByMonth[(string) $month] = $this->sortedFingerprintValues($accounts);
            }
            ksort($coverageByMonth);

            $platforms[(string) $platform] = [
                'status' => $state['status'] ?? null,
                'evidence' => $state['evidence'] ?? null,
                'closure_months' => $this->sortedFingerprintValues($state['closure_months'] ?? []),
                'available_accounts' => $this->sortedFingerprintValues($state['available_accounts'] ?? []),
                'missing_accounts' => $this->sortedFingerprintValues($state['missing_accounts'] ?? []),
                'available_accounts_by_month' => $availableByMonth,
                'coverage_by_month' => $coverageByMonth,
                'filter_rows' => (bool) ($state['filter_rows'] ?? false),
            ];
        }
        ksort($platforms);

        return [
            'platforms' => $platforms,
            'period_advice' => $availability['period_advice'] ?? null,
        ];
    }

    /** @return list<string> */
    private function sortedFingerprintValues(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $values = array_values(array_unique(array_map('strval', $values)));
        sort($values, SORT_STRING);

        return $values;
    }

    /** The same dashboard presentation over a pinned provisional month. */
    private function operationalPayload(Request $request): array
    {
        abort_unless(ReportUserAccess::canViewCampaigns($request), 403);
        $filters = $this->filters($request);
        $month = substr($filters['start_date'], 0, 7);
        abort_unless($filters['start_date'] === $month.'-01'
            && MonthlyOperationalPeriod::forMonth($month, MonthlyOperationalPeriod::CAMPAIGNS) !== null
            && MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, $month), 404);

        $run = DB::table('campaign_operational_months as m')
            ->join('campaign_operational_runs as r', 'r.id', '=', 'm.active_run_id')
            ->where('m.month_key', $month)->where('r.month_key', $month)
            ->where('r.status', 'completed')->first(['r.*']);
        if ($run === null) {
            return $this->operationalBlockedPayload($request, 'No existe una atribución operativa activa para este mes.');
        }
        $evidence = json_decode($run->economic_evidence, true);
        $endDate = $evidence['end_date'] ?? null;
        $monthEnd = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', 'Europe/Madrid')->endOfMonth()->toDateString();
        if (! is_string($endDate) || $endDate < $month.'-01' || $endDate > $monthEnd
            || ($filters['end_date'] !== '' && $filters['end_date'] < $endDate)) {
            return $this->operationalBlockedPayload($request, 'El rango solicitado no coincide con la cobertura de la atribución operativa.');
        }
        try {
            $source = app(OperationalInterestSourceReader::class)->open((int) substr($month, 0, 4), (int) substr($month, 5, 2), true);
            $economic = $this->operationalEconomicContext($month, $endDate, CampaignBusinessScope::CONSOLIDATED);
            if ($source['run_id'] !== (int) $run->interest_run_id || $source['projection_key'] !== $run->projection_key
                || $source['utm_contract_version'] !== (int) $run->utm_contract_version
                || $economic['fingerprint'] !== $run->economic_fingerprint
                || ! app(CampaignPublicationReadiness::class)->operationalRelationshipIsCurrent($run, $source, $endDate)) {
                return $this->operationalBlockedPayload($request, 'La atribución quedó obsoleta al cambiar una fuente; debe reconstruirse administrativamente.');
            }
            $renderRequest = Request::create('/informes/campanas', 'GET', array_merge($request->query(), [
                'start_date' => $month.'-01', 'end_date' => $endDate,
            ]));
            $renderFilters = $this->filters($renderRequest);
            foreach (['account_id', 'source_acquired', 'medium_acquired', 'campaign_acquired',
                'commercial_user', 'vehicle_interest'] as $unsupported) {
                abort_if(filled($renderFilters[$unsupported] ?? null), 422, 'Filtro no respaldado por la proyección provisional.');
            }
            $base = $this->platformOnlySummary($renderRequest);
            $period = $this->period($renderFilters);
            $availablePlatforms = $economic['closure_status'] === 'closed'
                ? array_values(array_unique(array_column($economic['snapshot_rows'], 'platform')))
                : array_keys(array_filter($base['availability']['platforms'], static fn (array $state): bool => in_array($state['status'] ?? null, ['available', 'partial'], true)));
            $metricRows = array_values(array_filter(
                $this->availablePlatformRows(
                    $this->metricRows($renderFilters, $this->economicEvidence($period, $renderFilters)),
                    $base['availability'],
                ),
                static fn (array $row): bool => in_array($row['platform'] ?? null, $availablePlatforms, true)
            ));
            $attributions = $this->operationalAttributionRows((int) $run->id, $renderFilters);
            $opportunityComplete = (bool) $run->opportunity_coverage_complete;
            abort_if(! $opportunityComplete && collect(['has_opportunity', 'has_reservation', 'has_sale'])
                ->contains(static fn (string $field): bool => filled($renderFilters[$field] ?? null)), 422,
                'La evidencia de Opportunity no admite ese filtro.');
            $allRows = $this->applyOperationalClassifications($this->mergeRows($metricRows, $attributions, $renderFilters));
            // mergeRows() deliberately exposes campaign aggregates, not
            // individual opportunity identities. Use only materialized,
            // relationship-derived counters; never infer confirmation from
            // UTM fields or from the presence of an aggregate row.
            $confirmedOpportunityEvidence = collect($allRows)->contains(
                static fn (array $row): bool => collect([
                    $row['opportunities'] ?? 0, $row['reservations'] ?? 0,
                    $row['sales'] ?? 0, $row['purchases'] ?? 0,
                    $row['appraisals_generated'] ?? 0,
                ])->contains(static fn ($value): bool => (int) $value > 0)
            );
            if (! $opportunityComplete) {
                $allRows = array_map(static function (array $row): array {
                    $row['classification'] = 'Sin datos suficientes';

                    return $row;
                }, $allRows);
            } else {
                $benchmarks = $this->benchmarks($this->platformRows($allRows));
                $allRows = array_map(function (array $row) use ($benchmarks): array {
                    $row['classification'] = $this->classifier->classify($row, $benchmarks);

                    return $row;
                }, $allRows);
            }
            $rows = $this->mainCampaignRows($allRows, $renderFilters);
            $campaigns = app(CampaignCurrentStatusService::class)->decorate($this->campaignEntityRows($rows));
            $totals = $this->withRatios(array_merge($base['kpis'], [
                'spend' => round((float) array_sum(array_column($rows, 'spend')), 2),
                'impressions' => (int) array_sum(array_column($rows, 'impressions')),
                'clicks' => (int) array_sum(array_column($rows, 'clicks')),
                'platform_leads' => collect($rows)->contains(static fn (array $row): bool => $row['platform_leads'] !== null)
                    ? array_sum(array_map(static fn (array $row): int => (int) ($row['platform_leads'] ?? 0), $rows)) : null,
                'platform_conversions' => array_sum(array_column($rows, 'platform_conversions')),
                'leads_salesforce' => array_sum(array_column($rows, 'leads_salesforce')),
                'opportunities' => $confirmedOpportunityEvidence ? array_sum(array_column($rows, 'opportunities')) : null,
                'reservations' => $confirmedOpportunityEvidence ? array_sum(array_column($rows, 'reservations')) : null,
                'live_reservations' => $confirmedOpportunityEvidence ? array_sum(array_column($rows, 'live_reservations')) : null,
                'fallen_reservations' => $confirmedOpportunityEvidence ? array_sum(array_column($rows, 'fallen_reservations')) : null,
                'sales' => $confirmedOpportunityEvidence ? array_sum(array_column($rows, 'sales')) : null,
                'sale_amount' => $confirmedOpportunityEvidence && collect($rows)->contains(static fn (array $row): bool => $row['sale_amount'] !== null)
                    ? array_sum(array_map(static fn (array $row): float => (float) ($row['sale_amount'] ?? 0), $rows)) : null,
                'appraisals_generated' => $confirmedOpportunityEvidence ? array_sum(array_column($rows, 'appraisals_generated')) : null,
                'purchases' => $confirmedOpportunityEvidence ? array_sum(array_column($rows, 'purchases')) : null,
            ]));
            $totals = $this->applyBusinessScopeCapabilities($totals, $renderFilters['business_scope']);
            $totals['interests_salesforce'] = $totals['leads_salesforce'];
            $totals['result_count'] = $confirmedOpportunityEvidence ? $this->resultCountForTotals($totals, $renderFilters['context']) : null;
            $totals['cost_per_result'] = $confirmedOpportunityEvidence ? $this->divide($totals['spend'], $totals['result_count']) : null;
            $base['period_mode'] = 'operational_provisional';
            $base['periodo_actual']['fin'] = $endDate;
            $base['availability']['mode'] = 'operational_provisional';
            $base['availability']['interest_dependent'] = ['status' => 'available', 'source' => 'operational_provisional'];
            $base['availability']['attribution'] = ['status' => 'available', 'run_id' => (int) $run->id];
            $base['availability']['opportunity_dependent'] = [
                'status' => $opportunityComplete ? 'available' : ($confirmedOpportunityEvidence ? 'partial' : 'unavailable'),
                'reason' => $opportunityComplete ? null : ($confirmedOpportunityEvidence
                    ? 'Se muestran únicamente oportunidades confirmadas; la cobertura restante sigue pendiente.'
                    : 'No hay oportunidades confirmadas para este período.'),
            ];
            $operationalEvidence = [
                'month' => $month, 'economic_state' => $evidence['closure_status'],
                'economic_version' => $evidence['closure_version'], 'interest_run_id' => (int) $run->interest_run_id,
                'attribution_run_id' => (int) $run->id, 'interest_cutoff_at' => $run->interest_cutoff_at,
                'interest_observed_at' => $run->interest_observed_at,
                'coverage' => $source['coverage'], 'incidents_count' => (int) $run->incidents_count,
            ];
            $base['operational_evidence'] = ReportUserAccess::isAdmin($request)
                ? $operationalEvidence
                : [
                    'month' => $month,
                    'economic_state' => $evidence['closure_status'],
                    'provisional' => true,
                ];
            $base['kpis'] = $totals;
            $base['campaigns'] = $campaigns;
            // The platform comparison must use the same already-filtered campaign
            // universe as the operational KPIs.  The platform-only summary is only
            // economic evidence and deliberately has no Salesforce attribution.
            $base['platform_comparison'] = $this->operationalPlatformBars(
                $rows,
                $opportunityComplete || $confirmedOpportunityEvidence,
                $renderFilters['context'],
            );
            $base['rankings'] = $this->rankingsFromRows($campaigns, $renderFilters);
            if (! $opportunityComplete && ! $confirmedOpportunityEvidence) {
                foreach (['top_opportunities', 'top_reservations', 'top_sales', 'top_purchases', 'top_sale_amount', 'best_roas', 'best_cost_per_sale', 'best_cost_per_purchase'] as $key) {
                    $base['rankings'][$key] = [];
                }
            }
            $base['attribution_built_at'] = $run->completed_at;
            $base['salesforce_interests_synced_at'] = $run->interest_observed_at;
            $base['dataset_cutoff_at'] = $run->interest_cutoff_at;
            $base['dataset_freshness_reason'] = 'Intereses operativos provisionales; cierre económico y fuentes comerciales versionados por separado.';
            $base['warnings'] = [
                'Atribución operativa provisional de '.$month.'; no constituye certificación histórica ni sustituye el informe publicado.',
                ...($opportunityComplete ? [] : [$confirmedOpportunityEvidence
                    ? 'Resultados comerciales confirmados con cobertura incompleta; las relaciones pendientes no se presentan como válidas.'
                    : 'Resultados comerciales no disponibles: no hay relaciones confirmadas en el universo atribuible.']),
            ];
            if (! ReportUserAccess::isAdmin($request)) {
                $base['warnings'] = [
                    'Datos operativos provisionales de '.$month.'; no constituyen una certificación histórica.',
                    ...($opportunityComplete ? [] : ['La cobertura de resultados comerciales puede estar incompleta.']),
                ];
            }
            $base['public_warnings'] = $base['warnings'];
            $base['filters']['lead_types'] = [
                ['value' => 'venta', 'label' => 'Venta'],
                ['value' => 'venta_con_cambio', 'label' => 'Venta con cambio'],
                ['value' => 'tasacion', 'label' => 'Tasación'],
            ];
            $base['ok'] = $campaigns !== [];
            app(OperationalInterestSourceReader::class)->assertCurrent($source);
            $current = DB::table('campaign_operational_months')->where('month_key', $month)->value('active_run_id');
            if ((int) $current !== (int) $run->id
                || $this->operationalEconomicContext($month, $endDate, CampaignBusinessScope::CONSOLIDATED)['fingerprint'] !== $run->economic_fingerprint
                || ! app(CampaignPublicationReadiness::class)->operationalRelationshipIsCurrent($run, $source, $endDate)) {
                return $this->operationalBlockedPayload($request, 'Las fuentes cambiaron durante la lectura.');
            }

            return ['summary' => $base, 'campaigns' => $campaigns, 'rankings' => $base['rankings']];
        } catch (Throwable $exception) {
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            return $this->operationalBlockedPayload($request, 'No puede acreditarse la vigencia de la atribución operativa.');
        }
    }

    /**
     * Prefer the certified global source. Only an exact enabled month can
     * fall back to the active monthly projection, so an arbitrary date range
     * can never widen the operational scope or select a different source.
     */
    private function automaticOperationalPayload(Request $request): ?array
    {
        if (! ReportUserAccess::canViewCampaigns($request) || ! $this->isOperationalMonthRequest($request)) {
            return null;
        }

        $operationalRequest = Request::createFrom($request);
        $operationalRequest->query->set('source', 'operational');

        return $this->operationalPayload($operationalRequest);
    }

    private function isOperationalMonthRequest(Request $request): bool
    {
        $filters = $this->filters($request);
        $month = substr($filters['start_date'], 0, 7);
        $period = MonthlyOperationalPeriod::forMonth($month, MonthlyOperationalPeriod::CAMPAIGNS);

        if ($period === null || ! MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, $month)
            || $filters['start_date'] !== $period['start']) {
            return false;
        }

        return $filters['end_date'] === '' || str_starts_with($filters['end_date'], $month.'-');
    }

    private function operationalBlockedPayload(Request $request, string $reason): array
    {
        $summary = $this->platformOnlySummary($request);
        $summary['operational_fallback'] = true;
        $summary['operational_fallback_reason'] = ReportUserAccess::isAdmin($request)
            ? $reason
            : 'La atribución operativa no está disponible; se muestran los datos oficiales disponibles.';
        $summary['warnings'][] = $summary['operational_fallback_reason'];
        $summary['public_warnings'] = $summary['warnings'];

        return ['summary' => $summary, 'campaigns' => $summary['campaigns'], 'rankings' => $summary['rankings']];
    }

    private function withoutOpportunityMetrics(array $row): array
    {
        foreach (['opportunities', 'reservations', 'live_reservations', 'fallen_reservations', 'sales', 'sale_amount',
            'appraisals_generated', 'purchases', 'appraisal_amount', 'cost_per_opportunity', 'cost_per_reservation',
            'cost_per_sale', 'cost_per_appraisal', 'cost_per_purchase', 'roas', 'estimated_roi',
            'lead_to_opportunity', 'opportunity_to_reservation', 'reservation_to_sale', 'lead_to_sale',
            'lead_to_purchase', 'opportunity_to_purchase', 'result_count', 'cost_per_result'] as $field) {
            $row[$field] = null;
        }

        return $row;
    }

    private function operationalAttributionRows(int $runId, array $filters): array
    {
        $query = DB::table('campaign_operational_attributions')->where('run_id', $runId)
            ->whereNotIn('campaign_source_type', ['excluded_campaign', 'ambiguous_attribution']);
        foreach (['platform', 'campaign_id', 'interest_status', 'interest_origin_delegation', 'interest_origin_zone', 'interest_type'] as $field) {
            $filter = match ($field) {
                'interest_origin_delegation' => 'delegation', 'interest_origin_zone' => 'zone',
                'interest_type' => 'lead_type', default => $field,
            };
            if (filled($filters[$filter] ?? null)) {
                $query->where($field, $filters[$filter]);
            }
        }
        $this->applyBusinessScopeFilter($query, $filters);
        if (filled($filters['campaign_name'] ?? null)) {
            $names = (array) $filters['campaign_name'];
            $query->whereIn('campaign_name', $names);
        }
        if (filled($filters['search'] ?? null)) {
            $query->where(function ($search) use ($filters): void {
                $value = '%'.$filters['search'].'%';
                $search->where('campaign_name', 'like', $value)->orWhere('campaign_id', 'like', $value);
            });
        }
        foreach (['has_opportunity', 'has_reservation', 'has_sale'] as $field) {
            $value = $this->booleanFilter($filters[$field] ?? null);
            if ($value !== null) {
                $query->where($field, $value);
            }
        }
        $this->applyCampaignContextFilter($query, $filters);

        return $query->select([
            'platform', 'account_id', 'campaign_id', 'campaign_name',
            DB::raw('MIN(campaign_source_type) as campaign_source_type'),
            DB::raw('NULL as source_acquired'), DB::raw('NULL as medium_acquired'),
            DB::raw('NULL as campaign_acquired'), DB::raw('NULL as source_campaign_name'),
            DB::raw('MIN(campaign_type) as campaign_type'),
            DB::raw('NULL as acquired_id'), DB::raw('NULL as content_acquired'),
            DB::raw('MIN(match_status) as match_status'),
            DB::raw('COUNT(DISTINCT interest_key) as leads_salesforce'),
            DB::raw('COUNT(DISTINCT CASE WHEN has_opportunity = 1 THEN opportunity_key END) as opportunities'),
            DB::raw('COUNT(DISTINCT CASE WHEN has_reservation = 1 THEN opportunity_key END) as reservations'),
            DB::raw("COUNT(DISTINCT CASE WHEN has_reservation = 1 AND (campaign_type = 'tasacion' OR has_sale = 0) THEN opportunity_key END) as live_reservations"),
            DB::raw("COUNT(DISTINCT CASE WHEN has_reservation = 1 AND campaign_type <> 'tasacion' AND has_sale = 1 THEN opportunity_key END) as fallen_reservations"),
            DB::raw("COUNT(DISTINCT CASE WHEN has_sale = 1 AND campaign_type <> 'tasacion' THEN opportunity_key END) as sales"),
            DB::raw("SUM(CASE WHEN has_sale = 1 AND campaign_type <> 'tasacion' THEN COALESCE(sale_amount, 0) ELSE 0 END) as sale_amount"),
            DB::raw("COUNT(DISTINCT CASE WHEN has_sale = 1 AND campaign_type <> 'tasacion' AND sale_amount IS NOT NULL THEN opportunity_key END) as sale_amount_rows"),
            DB::raw("COUNT(DISTINCT CASE WHEN has_opportunity = 1 AND campaign_type = 'tasacion' THEN opportunity_key END) as appraisals_generated"),
            DB::raw("COUNT(DISTINCT CASE WHEN has_purchase = 1 AND campaign_type = 'tasacion' THEN opportunity_key END) as purchases"),
            DB::raw('0 as appraisal_amount'), DB::raw('0 as appraisal_amount_rows'),
        ])->groupBy('platform', 'account_id', 'campaign_id', 'campaign_name')->get()
            ->map(fn (object $row): array => $this->normalizeDashboardRow((array) $row))->all();
    }

    private function assertCertifiedInterestDataset(): void
    {
        app(InterestGenerationReader::class)->generation();
    }

    /** @return array{0: array<string, mixed>, 1: array<int, string>} */
    private function platformOnlyFilters(array $filters): array
    {
        $blocked = [];
        foreach ([
            'source_acquired', 'medium_acquired', 'campaign_acquired', 'delegation', 'zone', 'interest_status',
            'lead_type', 'has_opportunity', 'has_reservation', 'has_sale', 'commercial_user', 'vehicle_interest',
            'classification',
        ] as $key) {
            if (filled($filters[$key] ?? null)) {
                $blocked[] = $key;
            }
            $filters[$key] = '';
        }
        if (($filters['campaign_source_type'] ?? '') !== '' && $filters['campaign_source_type'] !== 'platform_campaign') {
            $blocked[] = 'campaign_source_type';
            $filters['campaign_source_type'] = '';
        }

        return [$filters, $blocked];
    }

    /** @return array<string, mixed> */
    private function platformAvailability(array $economicEvidence, array $filters): array
    {
        $states = [];
        $latest = null;
        foreach (['meta', 'google_ads'] as $platform) {
            if ($economicEvidence['blocked_reason'] !== null) {
                $states[$platform] = [
                    'status' => 'blocked',
                    'reason' => $economicEvidence['blocked_reason'],
                    'synced_at' => null,
                    'run_id' => null,
                    'evidence' => null,
                ];

                continue;
            }

            $closureMonths = $economicEvidence['closure_months_by_platform'][$platform];
            $requiredAccounts = CampaignBusinessScope::accounts($filters['business_scope'], $platform);
            $syncEvidence = $this->platformSyncEvidence(
                $platform,
                $economicEvidence['open_segments'],
                $requiredAccounts,
            );
            $availableAccountsByMonth = [];
            foreach ($economicEvidence['closed_months'] as $closedMonth) {
                $availableAccountsByMonth[$closedMonth] = array_values(array_unique(array_map(
                    'strval',
                    $economicEvidence['snapshot_accounts_by_month_and_platform'][$platform][$closedMonth] ?? [],
                )));
            }
            $availableAccountsByMonth = array_replace($availableAccountsByMonth, $syncEvidence['available_accounts_by_month']);
            $allMonths = array_values(array_unique(array_merge(
                $economicEvidence['closed_months'],
                array_keys($syncEvidence['available_accounts_by_month']),
            )));
            $missingByMonth = [];
            $unionAvailableAccounts = [];
            foreach ($allMonths as $month) {
                $covered = array_values(array_intersect($requiredAccounts, $availableAccountsByMonth[$month] ?? []));
                $availableAccountsByMonth[$month] = $covered;
                $unionAvailableAccounts = array_values(array_unique(array_merge($unionAvailableAccounts, $covered)));
                $missing = array_values(array_diff($requiredAccounts, $covered));
                if ($missing !== []) {
                    $missingByMonth[$month] = $missing;
                }
            }
            $unionMissingAccounts = array_values(array_diff($requiredAccounts, $unionAvailableAccounts));
            $hasAnyCoverage = $unionAvailableAccounts !== [];
            $complete = $allMonths !== [] && $missingByMonth === [] && $syncEvidence['available'];
            $status = $complete ? 'available' : ($hasAnyCoverage ? 'partial' : 'blocked');
            $evidence = $economicEvidence['closed_months'] === []
                ? 'sync_run'
                : ($economicEvidence['open_segments'] === [] ? 'closure_snapshot' : 'mixed');
            $filterRows = $status === 'partial'
                || ($status === 'blocked' && ($economicEvidence['closed_months'] !== [] || $syncEvidence['filter_rows']));
            if ($status !== 'available') {
                $reason = $status === 'partial'
                    ? sprintf('Cobertura parcial por mes de %s: %s. Las cuentas sin evidencia no se representan como inversión cero.', $platform, implode('; ', array_map(static fn (string $month, array $accounts): string => $month.': faltan '.implode(', ', $accounts), array_keys($missingByMonth), array_values($missingByMonth))))
                    : ($economicEvidence['closed_months'] !== [] && $economicEvidence['open_segments'] === []
                        ? 'El snapshot certificado de los meses cerrados no contiene cobertura para la cuenta solicitada; no se reabre ni se sustituye el histórico certificado.'
                        : ($syncEvidence['reason'] ?? 'No existe cobertura auditable para el período solicitado.'));
                $states[$platform] = [
                    'status' => $status,
                    'reason' => $reason,
                    'synced_at' => $syncEvidence['synced_at']?->toDateTimeString(),
                    'run_id' => $syncEvidence['run_ids'][0] ?? null,
                    'evidence' => $evidence,
                    'available_accounts' => $unionAvailableAccounts,
                    'missing_accounts' => $unionMissingAccounts,
                    'available_accounts_by_month' => $availableAccountsByMonth,
                    'coverage_by_month' => $missingByMonth,
                    'filter_rows' => $filterRows,
                ];

                continue;
            }

            $syncedAt = $syncEvidence['synced_at'];
            if ($syncedAt !== null && ($latest === null || $syncedAt->greaterThan($latest))) {
                $latest = $syncedAt;
            }
            $states[$platform] = [
                'status' => 'available',
                'reason' => null,
                'synced_at' => $syncedAt?->toDateTimeString(),
                'run_id' => $syncEvidence['run_ids'][0] ?? null,
                'evidence' => $closureMonths === [] ? 'sync_run' : ($economicEvidence['open_segments'] === [] ? 'closure_snapshot' : 'mixed'),
                'closure_months' => $closureMonths,
                'available_accounts' => $unionAvailableAccounts,
                'available_accounts_by_month' => $availableAccountsByMonth,
                'filter_rows' => false,
            ];
        }

        return [
            'platforms' => $states,
            'latest_synced_at' => $latest?->toDateTimeString(),
            'period_advice' => $economicEvidence['period_advice'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function withoutInterestDependentMetrics(array $row): array
    {
        foreach ([
            'interests_salesforce', 'leads_salesforce', 'opportunities', 'reservations', 'live_reservations',
            'fallen_reservations', 'sales', 'sale_amount', 'appraisals_generated', 'purchases', 'appraisal_amount',
            'cost_per_lead', 'cost_per_opportunity', 'cost_per_reservation', 'cost_per_sale', 'cost_per_appraisal',
            'cost_per_purchase', 'roas', 'estimated_roi', 'result_count', 'cost_per_result', 'click_to_lead_salesforce',
            'lead_to_opportunity', 'opportunity_to_reservation', 'reservation_to_sale', 'lead_to_sale',
            'lead_to_purchase', 'opportunity_to_purchase',
        ] as $field) {
            $row[$field] = null;
        }

        return $row;
    }

    /** @return array<string, mixed> */
    private function platformOnlyTotals(array $rows): array
    {
        $platformLeadsAvailable = collect($rows)->contains(static fn (array $row): bool => $row['platform_leads'] !== null);

        return [
            'spend' => round((float) array_sum(array_column($rows, 'spend')), 2),
            'impressions' => (int) array_sum(array_column($rows, 'impressions')),
            'clicks' => (int) array_sum(array_column($rows, 'clicks')),
            'platform_leads' => $platformLeadsAvailable ? (int) array_sum(array_map(static fn (array $row): int => (int) ($row['platform_leads'] ?? 0), $rows)) : null,
            'platform_conversions' => collect($rows)->contains(static fn (array $row): bool => $row['platform_conversions'] !== null)
                ? (float) array_sum(array_map(static fn (array $row): float => (float) ($row['platform_conversions'] ?? 0), $rows)) : null,
            'ctr' => $this->divide(array_sum(array_column($rows, 'clicks')), array_sum(array_column($rows, 'impressions'))),
            'cpc' => $this->divide(array_sum(array_column($rows, 'spend')), array_sum(array_column($rows, 'clicks'))),
            'interests_salesforce' => null,
            'leads_salesforce' => null,
            'opportunities' => null,
            'reservations' => null,
            'live_reservations' => null,
            'fallen_reservations' => null,
            'sales' => null,
            'sale_amount' => null,
            'appraisals_generated' => null,
            'purchases' => null,
            'appraisal_amount' => null,
            'cost_per_lead' => null,
            'cost_per_opportunity' => null,
            'cost_per_reservation' => null,
            'cost_per_sale' => null,
            'cost_per_appraisal' => null,
            'cost_per_purchase' => null,
            'roas' => null,
            'estimated_roi' => null,
            'result_count' => null,
            'cost_per_result' => null,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function platformOnlyBars(array $rows): array
    {
        return collect($rows)->groupBy('platform')->map(function (Collection $items, string $platform): array {
            $totals = $this->platformOnlyTotals($items->all());

            return array_merge(['platform' => $platform], $totals);
        })->sortByDesc('spend')->values()->all();
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    private function platformOnlyRankings(array $rows): array
    {
        return [
            'top_spend' => $this->top(array_values(array_filter($rows, static fn (array $row): bool => (float) ($row['spend'] ?? 0) > 0)), 'spend'),
            'top_impressions' => $this->top($rows, 'impressions'),
            'best_ctr' => $this->top($rows, 'ctr', requireValue: true),
            'worst_ctr' => $this->top($rows, 'ctr', ascending: true, requireValue: true),
            'best_cpc' => $this->top($rows, 'cpc', ascending: true, requireValue: true),
            'worst_cpc' => $this->top($rows, 'cpc', requireValue: true),
            'best_lead_to_opportunity' => $this->top($rows, 'lead_to_opportunity', requireValue: true),
            'worst_lead_to_opportunity' => $this->top($rows, 'lead_to_opportunity', ascending: true, requireValue: true),
        ];
    }

    /** @return array<string, mixed> */
    private function platformOnlyFilterOptions(string $businessScope = CampaignBusinessScope::HR_MOTOR): array
    {
        return [
            'business_scopes' => CampaignBusinessScope::options(),
            'campaign_types' => [
                ['value' => 'all', 'label' => 'Todos'], ['value' => 'venta', 'label' => 'Venta'],
                ['value' => 'tasacion', 'label' => 'Tasación'], ['value' => 'exposicion', 'label' => 'Exposición'],
                ['value' => 'branding', 'label' => 'Branding'], ['value' => 'otros', 'label' => 'Otros'],
            ],
            'lead_types' => [],
            'platforms' => $this->distinctMetricField('platform', $businessScope, true),
            'source_types' => [['value' => 'platform_campaign', 'label' => 'Campaña plataforma']],
            'classifications' => ['Potenciar', 'Revisar', 'Parar', 'Revisar tracking', 'Sin datos suficientes'],
            'campaign_statuses' => [['value' => 'active', 'label' => 'Activas'], ['value' => 'inactive', 'label' => 'Inactivas']],
            'accounts' => DB::table('campaign_platform_daily_metrics')->select('account_id', DB::raw('MIN(account_name) as account_name'))
                ->whereNotNull('account_id')->tap(fn ($query) => $this->applyBusinessScopeFilter($query, ['business_scope' => $businessScope]))
                ->groupBy('account_id')->orderBy('account_id')->get()
                ->map(fn ($row) => ['id' => $row->account_id, 'name' => $row->account_name])->all(),
            'campaign_ids' => $this->distinctMetricField('campaign_id', $businessScope, true),
            'campaign_names' => $this->distinctMetricField('campaign_name', $businessScope, true),
            'months' => $this->monthOptions(),
        ];
    }

    /** @return array<int, string> */
    private function distinctMetricField(string $field, string $businessScope = CampaignBusinessScope::HR_MOTOR, bool $scopeIsExplicit = false): array
    {
        $query = DB::table('campaign_platform_daily_metrics')->whereNotNull($field)->where($field, '<>', '');
        $this->applyBusinessScopeFilter($query, [
            'business_scope' => $businessScope,
            'business_scope_explicit' => $scopeIsExplicit,
        ]);

        return $query
            ->distinct()->orderBy($field)->pluck($field)->map(static fn ($value): string => (string) $value)->all();
    }

    private function buildKpiAuditPayload(array $filters, array $period, string $metric): array
    {
        $visibleRows = $this->visibleCampaignRows($filters, $period);
        $items = $this->kpiAuditRows($visibleRows, $filters, $period, $metric);

        return [
            'ok' => true,
            'metric' => $metric,
            'metric_label' => $this->auditMetricLabel($metric),
            'selected_context' => $filters['context'],
            'selected_context_label' => $this->contextLabel($filters['context']),
            'periodo_actual' => [
                'inicio' => $period['start'],
                'fin' => $period['end'],
            ],
            'total' => count($items),
            'items' => $items,
        ];
    }

    public function filters(Request $request): array
    {
        $requestedBusinessScope = $request->query('business_scope');
        try {
            $businessScope = CampaignBusinessScope::normalize($requestedBusinessScope);
        } catch (\InvalidArgumentException $exception) {
            abort(422, $exception->getMessage());
        }
        $requestedType = $this->normalizeContext($request->string('campaign_type')->toString());
        $context = $requestedType !== 'all'
            ? $requestedType
            : $request->string('context')->toString();

        $filters = [
            'start_date' => $request->string('start_date')->toString(),
            'end_date' => $request->string('end_date')->toString(),
            'platform' => $request->string('platform')->toString(),
            'account_id' => $request->string('account_id')->toString(),
            'business_scope' => $businessScope,
            'business_scope_explicit' => $request->query->has('business_scope'),
            'search' => $request->string('search')->toString(),
            'context' => $this->normalizeContext($context),
            'campaign_status' => $this->normalizeCampaignStatus($request->string('campaign_status')->toString()),
            'campaign_source_type' => $request->string('campaign_source_type')->toString(),
            'source_acquired' => $request->string('source_acquired')->toString(),
            'medium_acquired' => $request->string('medium_acquired')->toString(),
            'campaign_acquired' => $request->string('campaign_acquired')->toString(),
            'campaign_id' => $request->string('campaign_id')->toString(),
            'campaign_name' => $this->campaignNameFilter($request->input('campaign_name')),
            'campaign_type' => $requestedType === 'all' ? '' : $requestedType,
            'delegation' => $request->string('delegation')->toString(),
            'zone' => $request->string('zone')->toString(),
            'interest_status' => $request->string('interest_status')->toString()
                ?: $request->string('lead_status')->toString(),
            'lead_type' => $this->normalizeLeadTypeFilter($request->string('lead_type')->toString()),
            'has_opportunity' => $request->string('has_opportunity')->toString(),
            'has_reservation' => $request->string('has_reservation')->toString(),
            'has_sale' => $request->string('has_sale')->toString(),
            'classification' => $request->string('classification')->toString(),
            'commercial_user' => $request->string('commercial_user')->toString(),
            'vehicle_interest' => $request->string('vehicle_interest')->toString(),
        ];

        if (filled($filters['account_id'])
            && $businessScope !== CampaignBusinessScope::CONSOLIDATED
            && ! collect(CampaignBusinessScope::accountPairs($businessScope))->contains(
                static fn (array $pair): bool => ($filters['platform'] === '' || $pair['platform'] === $filters['platform'])
                    && $pair['account_id'] === (string) $filters['account_id']
            )) {
            abort(422, 'La cuenta publicitaria no pertenece al ámbito de negocio seleccionado.');
        }

        return $filters;
    }

    private function normalizeCampaignStatus(string $status): string
    {
        $status = strtolower(trim($status));

        return in_array($status, ['active', 'inactive'], true) ? $status : '';
    }

    private function buildPayload(array $filters, array $period, bool $includeDiagnostics = true, bool $includeFilters = true): array
    {
        $economicEvidence = $this->economicEvidence($period, $filters);
        $availability = $this->platformAvailability($economicEvidence, $filters);
        $metricRows = $this->availablePlatformRows($this->metricRows($filters, $economicEvidence), $availability);
        $attributionRows = $this->availablePlatformRows($this->attributionRows($filters, $period), $availability);
        $allCampaigns = $this->mergeRows($metricRows, $attributionRows, $filters);
        $allCampaigns = $this->applyOperationalClassifications($allCampaigns);
        $benchmarks = $this->benchmarks($this->platformRows($allCampaigns));

        $allCampaigns = array_map(function (array $row) use ($benchmarks): array {
            $row['classification'] = $this->classifier->classify($row, $benchmarks);

            return $row;
        }, $allCampaigns);

        $campaigns = $this->mainCampaignRows($allCampaigns, $filters);
        $executiveCampaigns = array_values(array_filter($campaigns, fn (array $row): bool => ($row['operational_classification'] ?? 'pending_review') !== 'test'));

        usort($campaigns, fn (array $a, array $b) => ($b['spend'] <=> $a['spend']) ?: ($b['leads_salesforce'] <=> $a['leads_salesforce']));
        usort($executiveCampaigns, fn (array $a, array $b) => ($b['spend'] <=> $a['spend']) ?: ($b['leads_salesforce'] <=> $a['leads_salesforce']));

        $attributionAnalytics = $this->attributionAnalytics($executiveCampaigns, $filters, $period);
        $summary = $this->summaryFromRows($executiveCampaigns, $allCampaigns, $filters, $period, $attributionAnalytics, $economicEvidence, $availability, $includeDiagnostics, $includeFilters);
        $summary['investment_closure'] = $this->investmentClosures->status($period['start']);
        $entityCampaigns = $this->campaignEntityRows($campaigns);
        $summary['campaign_universes'] = [
            'paid' => array_values(array_filter($entityCampaigns, fn (array $row): bool => ($row['operational_classification'] ?? null) !== 'test')),
            'salesforce_only' => [], // Deprecated campaign-entity universe; commercial attribution remains in its audit contract.
            'test' => array_values(array_filter($entityCampaigns, fn (array $row): bool => ($row['operational_classification'] ?? null) === 'test')),
            'pending_review' => array_values(array_filter($entityCampaigns, fn (array $row): bool => ($row['operational_classification'] ?? null) === 'pending_review')),
            'ambiguous' => array_values(array_filter($entityCampaigns, fn (array $row): bool => str_contains(mb_strtolower((string) ($row['match_status'] ?? '')), 'ambigu'))),
            'unattributed' => array_values(array_filter($entityCampaigns, fn (array $row): bool => blank($row['campaign_id'] ?? null) && blank($row['campaign_name'] ?? null))),
        ];
        $rankings = $this->rankingsFromRows($this->campaignEntityRows($executiveCampaigns), $filters);

        return [
            'summary' => $summary,
            'campaigns' => array_values($campaigns),
            'rankings' => $rankings,
        ];
    }

    private function visibleCampaignRows(array $filters, array $period): array
    {
        $economicEvidence = $this->economicEvidence($period, $filters);
        $availability = $this->platformAvailability($economicEvidence, $filters);
        $metricRows = $this->availablePlatformRows($this->metricRows($filters, $economicEvidence), $availability);
        $attributionRows = $this->availablePlatformRows($this->attributionRows($filters, $period), $availability);
        $allCampaigns = $this->mergeRows($metricRows, $attributionRows, $filters);
        $allCampaigns = $this->applyOperationalClassifications($allCampaigns);
        $benchmarks = $this->benchmarks($this->platformRows($allCampaigns));

        $allCampaigns = array_map(function (array $row) use ($benchmarks): array {
            $row['classification'] = $this->classifier->classify($row, $benchmarks);

            return $row;
        }, $allCampaigns);

        return $this->mainCampaignRows($allCampaigns, $filters);
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function availablePlatformRows(array $rows, array $availability): array
    {
        return array_values(array_filter(
            $rows,
            static function (array $row) use ($availability): bool {
                $state = $availability['platforms'][$row['platform'] ?? ''] ?? null;
                if (! is_array($state)) {
                    return false;
                }

                if (($state['status'] ?? null) === 'blocked'
                    && ! ($state['filter_rows'] ?? false)
                    && ($state['evidence'] ?? null) !== 'closure_snapshot') {
                    return true;
                }
                if (($state['status'] ?? null) === 'blocked') {
                    return false;
                }

                $availableAccounts = $state['available_accounts'] ?? null;
                $coverageAccountId = $row['coverage_account_id'] ?? $row['account_id'] ?? null;
                $coverageMonth = $row['_coverage_month'] ?? null;
                if (is_array($state['available_accounts_by_month'] ?? null) && $coverageMonth !== null) {
                    $availableAccounts = $state['available_accounts_by_month'][$coverageMonth] ?? [];
                }

                return ! is_array($availableAccounts)
                    || in_array((string) $coverageAccountId, array_map('strval', $availableAccounts), true);
            },
        ));
    }

    private function applyOperationalClassifications(array $rows): array
    {
        $classifications = CampaignOperationalClassification::query()->get()->keyBy(
            fn (CampaignOperationalClassification $row): string => implode('|', [$row->platform, $row->account_id, $row->campaign_id])
        );

        return array_map(function (array $row) use ($classifications): array {
            $campaignId = trim((string) ($row['campaign_id'] ?? ''));
            $key = implode('|', [(string) ($row['platform'] ?? ''), (string) ($row['account_id'] ?? ''), $campaignId]);
            $saved = $campaignId !== '' ? $classifications->get($key) : null;
            $row['operational_classification'] = $saved?->classification ?? 'pending_review';
            $row['operational_classification_reason'] = $saved?->reason ?? 'Pendiente de clasificación explícita por ID';
            $row['test_name_candidate'] = preg_match('/(?:^|[^a-z])(prueba|test)(?:[^a-z]|$)/i', (string) ($row['campaign_name'] ?? '')) === 1;

            return $row;
        }, $rows);
    }

    private function decodeJsonList(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function kpiAuditRows(array $visibleRows, array $filters, array $period, string $metric): array
    {
        if (! CampaignBusinessScope::hasCommercialMetrics($filters['business_scope'])
            && in_array($metric, ['opportunities', 'reservations', 'live_reservations', 'fallen_reservations', 'sales', 'appraisals_generated', 'purchases', 'result_count'], true)) {
            return [];
        }

        $includeAccount = (bool) ($filters['business_scope_explicit'] ?? false);
        $visibleRowKeys = array_fill_keys(array_map(fn (array $row): string => $this->rowKey($row, $includeAccount), $visibleRows), true);

        if ($visibleRowKeys === []) {
            return [];
        }

        $query = DB::table('campaign_lead_attributions as cla')
            ->leftJoinSub($this->canonicalCampaignAttributionSubquery(), 'ca', function ($join): void {
                $join->on('ca.interest_id', '=', 'cla.interest_id')
                    ->on('ca.platform', '=', 'cla.platform');
            })
            ->leftJoin('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at']);

        $this->applyLeadAttributionFilters($query, $filters, 'cla');
        $this->applyBusinessScopeFilter($query, $filters, 'cla', 'ca');

        if (filled($filters['campaign_source_type'] ?? null)) {
            if ($filters['campaign_source_type'] === 'platform_campaign') {
                $query->where('cla.platform', '<>', 'salesforce');
            } else {
                $query->where('cla.platform', 'salesforce');
            }
        }

        $this->applyCampaignContextFilter($query, $filters, 'cla');

        $items = [];

        $query
            ->select([
                'cla.id',
                'cla.interest_id',
                'cla.interest_functional_created_at',
                'cla.platform',
                DB::raw((($filters['business_scope_explicit'] ?? false)
                    ? 'COALESCE(cla.account_id, ca.account_id)'
                    : 'NULL').' as account_id'),
                'cla.campaign_id',
                'cla.campaign_name',
                'cla.source_campaign_name',
                'cla.campaign_type',
                'cla.opportunity_id',
                'cla.has_opportunity',
                'cla.has_reservation',
                'cla.has_sale',
                'cla.has_purchase',
                'cla.sold_amount',
                'cla.source_acquired',
                'cla.medium_acquired',
                'cla.campaign_acquired',
                'cla.acquired_id',
                'cla.content_acquired',
                'cla.interest_status',
                'cla.interest_type',
                'cla.interest_source',
                'cla.interest_original_source',
                'cla.interest_medium',
                'cla.interest_channel',
                'cla.interest_utm_term',
                'cla.interest_origin_delegation',
                'cla.interest_origin_zone',
                'cla.interest_owner_id',
                'cla.interest_owner_name',
                'cla.interest_is_deleted',
                'cla.interest_sync_run_id',
                'cla.interest_sync_cutoff_at',
                'cla.opportunity_relationship_status',
                'cla.commercial_user_id',
                'cla.commercial_user_name',
                'cla.vehicle_interest',
                'so.created_date as opportunity_created_date',
                'so.close_date as opportunity_close_date',
                'so.cv_signed_date',
                'so.record_type_name',
                'so.stage_name',
                'so.owner_id as opportunity_owner_id',
                'so.owner_name as opportunity_owner_name',
                'so.account_id',
                'so.portal_original as opportunity_portal_original',
                'so.portal_resolved as opportunity_portal_resolved',
                'so.opportunity_source_raw',
                'so.opportunity_source_normalized',
                'so.opo_for_importe_total',
                'so.is_deleted as opportunity_is_deleted',
                'so.deletion_detection_source as opportunity_deletion_source',
            ])
            ->orderBy('cla.id')
            ->chunkById(1000, function ($chunk) use (&$items, $visibleRowKeys, $metric, $includeAccount): void {
                foreach ($chunk as $row) {
                    $identity = $this->rowKey($this->attributionIdentityRow($row), $includeAccount);

                    if (! isset($visibleRowKeys[$identity])) {
                        continue;
                    }

                    if (! $this->qualifiesAuditMetric($row, $metric)) {
                        continue;
                    }

                    $entityKey = $this->auditEntityKey($row, $metric);

                    if ($entityKey === null) {
                        continue;
                    }

                    $items[$entityKey] ??= $this->emptyAuditRow($metric, $entityKey, (int) $row->id);

                    $this->accumulateAuditRow($items[$entityKey], $row);
                }
            }, 'cla.id', 'id');

        $rows = array_values(array_map(fn (array $item): array => $this->finalizeAuditRow($item), $items));

        usort($rows, function (array $left, array $right): int {
            return [
                $left['metric_date'] ?? '9999-12-31',
                $left['entity_id'] ?? '',
            ] <=> [
                $right['metric_date'] ?? '9999-12-31',
                $right['entity_id'] ?? '',
            ];
        });

        return $rows;
    }

    private function metricRows(array $filters, array $economicEvidence): array
    {
        $snapshotRows = collect($economicEvidence['snapshot_rows'])
            ->map(fn (array $row): array => $this->normalizeDashboardRow($row))
            ->filter(fn (array $row): bool => $this->snapshotRowMatchesMetricFilters($row, $filters))
            ->filter(fn (array $row): bool => $this->includeCampaignForContext($row, $filters));

        if ($economicEvidence['open_segments'] === []) {
            return $snapshotRows->values()->all();
        }

        $query = DB::table('campaign_platform_daily_metrics')
            ->where(function ($query) use ($economicEvidence): void {
                foreach ($economicEvidence['open_segments'] as $segment) {
                    $query->orWhere(function ($segmentQuery) use ($segment): void {
                        $segmentQuery->where('metric_date', '>=', $segment['start'])
                            ->where('metric_date', '<', $segment['end_exclusive']);
                    });
                }
            });

        $this->applyMetricFilters($query, $filters);

        $liveRows = $query
            ->select([
                'platform',
                'account_id',
                DB::raw('MIN(account_name) as account_name'),
                'campaign_id',
                'campaign_name',
                DB::raw('MIN(campaign_status) as campaign_status'),
                DB::raw('MIN(campaign_effective_status) as campaign_effective_status'),
                DB::raw('MIN(campaign_start_date) as campaign_start_date'),
                DB::raw('MIN(campaign_end_date) as campaign_end_date'),
                DB::raw('MIN(advertising_channel_type) as advertising_channel_type'),
                DB::raw('MIN(advertising_channel_sub_type) as advertising_channel_sub_type'),
                DB::raw('MAX(CASE WHEN COALESCE(spend, 0) > 0 THEN metric_date ELSE NULL END) as last_spend_date'),
                DB::raw('SUBSTR(metric_date, 1, 7) as coverage_year_month'),
                DB::raw("'platform_campaign' as campaign_source_type"),
                DB::raw('SUM(COALESCE(spend, 0)) as spend'),
                DB::raw('SUM(COALESCE(impressions, 0)) as impressions'),
                DB::raw('SUM(COALESCE(clicks, 0)) as clicks'),
                DB::raw('SUM(COALESCE(platform_leads, 0)) as platform_leads'),
                DB::raw('SUM(CASE WHEN platform_leads IS NOT NULL THEN 1 ELSE 0 END) as platform_leads_rows'),
                DB::raw('SUM(COALESCE(platform_conversions, 0)) as platform_conversions'),
            ])
            ->groupBy('platform', 'account_id', 'campaign_id', 'campaign_name')
            ->groupByRaw('SUBSTR(metric_date, 1, 7)')
            ->get()
            ->map(function ($row): array {
                $row = $this->normalizeDashboardRow((array) $row);
                $row['_coverage_month'] = filled($row['coverage_year_month'] ?? null) ? $row['coverage_year_month'].'-01' : null;

                return $row;
            })
            ->filter(fn (array $row): bool => $this->includeCampaignForContext($row, $filters))
            ->values()
            ->all();

        return $snapshotRows->concat($liveRows)->values()->all();
    }

    /** @return array{snapshot_rows: array<int, array<string, mixed>>, closed_months: array<int, string>, closure_months_by_platform: array<string, array<int, string>>, snapshot_accounts_by_platform: array<string, array<int, string>>, snapshot_accounts_by_month_and_platform: array<string, array<string, array<int, string>>>, open_segments: array<int, array{start:string, end_exclusive:string}>, blocked_reason: ?string} */
    private function economicEvidence(array $period, ?array $filters = null): array
    {
        $businessScope = CampaignBusinessScope::normalize($filters['business_scope'] ?? CampaignBusinessScope::HR_MOTOR);
        $start = $period['start_local']->startOfDay();
        $endExclusive = $period['end_local']->addDay()->startOfDay();
        $closures = DB::table('campaign_investment_closures as cic')
            ->leftJoin('campaign_investment_closure_snapshots as s', function ($join): void {
                $join->on('s.closure_id', '=', 'cic.id')->on('s.version', '=', 'cic.snapshot_version');
            })
            ->where('cic.status', 'closed')
            ->whereBetween('cic.month', [$start->startOfMonth()->toDateString(), $endExclusive->subDay()->startOfMonth()->toDateString()])
            ->get(['cic.id', 'cic.month', 'cic.snapshot_version', 's.economic_rows'])
            ->keyBy(fn ($closure): string => (string) $closure->month);

        $snapshotRows = [];
        $closedMonths = [];
        $closureMonthsByPlatform = ['meta' => [], 'google_ads' => []];
        $snapshotAccountsByPlatform = ['meta' => [], 'google_ads' => []];
        $snapshotAccountsByMonthAndPlatform = ['meta' => [], 'google_ads' => []];
        $openSegments = [];
        $cursor = $start->startOfMonth();

        while ($cursor->lessThan($endExclusive)) {
            $monthEnd = $cursor->addMonth();
            $segmentStart = $start->greaterThan($cursor) ? $start : $cursor;
            $segmentEnd = $endExclusive->lessThan($monthEnd) ? $endExclusive : $monthEnd;
            $month = $cursor->toDateString();
            $closure = $closures->get($month);

            if ($closure === null) {
                $openSegments[] = ['start' => $segmentStart->toDateString(), 'end_exclusive' => $segmentEnd->toDateString()];
            } elseif (! $segmentStart->equalTo($cursor) || ! $segmentEnd->equalTo($monthEnd)) {
                return $this->blockedEconomicEvidence('El período incluye días parciales de un mes económico cerrado; el snapshot mensual no puede prorratearse de forma verificable.', [$month]);
            } else {
                $rows = $this->validSnapshotRows($closure->economic_rows);
                if ($rows === null) {
                    return $this->blockedEconomicEvidence('El cierre económico solicitado no tiene un snapshot válido y no se sustituye con datos diarios.');
                }
                $rows = $this->investmentClosures->effectiveEconomicRows((int) $closure->id, $rows, (int) $closure->snapshot_version);
                $closedMonths[] = $month;
                foreach ($rows as $row) {
                    $row['_coverage_month'] = $month;
                    if (! CampaignBusinessScope::matches($businessScope, $row['platform'] ?? null, $row['account_id'] ?? null)) {
                        continue;
                    }
                    $snapshotRows[] = $row;
                    $closureMonthsByPlatform[$row['platform']][] = $month;
                    $snapshotAccountsByPlatform[$row['platform']][] = (string) $row['account_id'];
                    $snapshotAccountsByMonthAndPlatform[$row['platform']][$month][] = (string) $row['account_id'];
                }
            }
            $cursor = $monthEnd;
        }

        foreach ($closureMonthsByPlatform as $platform => $months) {
            $closureMonthsByPlatform[$platform] = array_values(array_unique($months));
            $snapshotAccountsByPlatform[$platform] = array_values(array_unique($snapshotAccountsByPlatform[$platform]));
            foreach ($snapshotAccountsByMonthAndPlatform[$platform] as $month => $accounts) {
                $snapshotAccountsByMonthAndPlatform[$platform][$month] = array_values(array_unique($accounts));
            }
        }

        return [
            'snapshot_rows' => $snapshotRows,
            'closed_months' => $closedMonths,
            'closure_months_by_platform' => $closureMonthsByPlatform,
            'snapshot_accounts_by_platform' => $snapshotAccountsByPlatform,
            'snapshot_accounts_by_month_and_platform' => $snapshotAccountsByMonthAndPlatform,
            'open_segments' => $openSegments,
            'blocked_reason' => null,
            'period_advice' => null,
        ];
    }

    /** @return array{snapshot_rows: array<int, array<string, mixed>>, closed_months: array<int, string>, closure_months_by_platform: array<string, array<int, string>>, snapshot_accounts_by_platform: array<string, array<int, string>>, snapshot_accounts_by_month_and_platform: array<string, array<string, array<int, string>>>, open_segments: array<int, array{start:string, end_exclusive:string}>, blocked_reason: string} */
    private function blockedEconomicEvidence(string $reason, array $partialClosedMonths = []): array
    {
        return [
            'snapshot_rows' => [],
            'closed_months' => [],
            'closure_months_by_platform' => ['meta' => [], 'google_ads' => []],
            'snapshot_accounts_by_platform' => ['meta' => [], 'google_ads' => []],
            'snapshot_accounts_by_month_and_platform' => ['meta' => [], 'google_ads' => []],
            'open_segments' => [],
            'blocked_reason' => $reason,
            'period_advice' => $partialClosedMonths === [] ? null : [
                'type' => 'partial_closed_month',
                'closed_months' => array_values(array_unique($partialClosedMonths)),
            ],
        ];
    }

    /** @return array<int, array<string, mixed>>|null */
    private function validSnapshotRows(mixed $snapshot): ?array
    {
        if (! is_string($snapshot)) {
            return null;
        }

        try {
            $rows = json_decode($snapshot, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (! is_array($rows) || $rows === []) {
            return null;
        }

        $normalized = [];
        foreach ($rows as $row) {
            if (! is_array($row)
                || ! in_array($row['platform'] ?? null, ['meta', 'google_ads'], true)
                || ! array_key_exists('campaign_id', $row)
                || ! array_key_exists('campaign_name', $row)
                || ! $this->snapshotNumericFieldsAreValid($row)) {
                return null;
            }

            $normalized[] = array_merge([
                'account_name' => null, 'campaign_status' => null, 'campaign_effective_status' => null,
                'campaign_start_date' => null, 'campaign_end_date' => null, 'advertising_channel_type' => null,
                'advertising_channel_sub_type' => null, 'last_spend_date' => null, 'campaign_source_type' => 'platform_campaign',
                'platform_leads' => 0, 'platform_leads_rows' => 0, 'platform_conversions' => 0,
            ], $row);
        }

        return $normalized;
    }

    private function snapshotNumericFieldsAreValid(array $row): bool
    {
        foreach (['spend', 'impressions', 'clicks', 'platform_leads', 'platform_leads_rows', 'platform_conversions'] as $field) {
            if (! array_key_exists($field, $row) || ! is_numeric($row[$field])) {
                return false;
            }
        }

        return true;
    }

    /** @return array{available: bool, partial: bool, reason: ?string, synced_at: ?CarbonImmutable, run_ids: array<int, int>, available_accounts: array<int, string>, available_accounts_by_month: array<string, array<int, string>>, missing_accounts: array<int, string>, filter_rows: bool} */
    private function platformSyncEvidence(string $platform, array $segments, array $accountIds): array
    {
        if ($segments === []) {
            return ['available' => true, 'partial' => false, 'reason' => null, 'synced_at' => null, 'run_ids' => [], 'available_accounts' => $accountIds, 'available_accounts_by_month' => [], 'missing_accounts' => [], 'filter_rows' => false];
        }

        if ($accountIds === []) {
            return [
                'available' => false,
                'partial' => false,
                'reason' => sprintf('No hay cuentas publicitarias configuradas para %s.', $platform),
                'synced_at' => null,
                'run_ids' => [],
                'available_accounts' => [],
                'available_accounts_by_month' => [],
                'missing_accounts' => $accountIds,
                'filter_rows' => true,
            ];
        }

        $latest = null;
        $runIds = [];
        $coveredBySegment = [];
        $coverageReasons = [];
        $runs = DB::table('report_sync_runs')
            ->where('dataset', 'campaign_platform_daily_metrics')
            ->where('source', $platform)
            ->whereNotNull('period_start_at')
            ->whereNotNull('period_end_at')
            ->where(function ($query) use ($segments): void {
                foreach ($segments as $segment) {
                    $query->orWhere(function ($segmentQuery) use ($segment): void {
                        $segmentQuery->where('period_start_at', '<', $segment['end_exclusive'])
                            ->where('period_end_at', '>', $segment['start']);
                    });
                }
            })
            ->orderByDesc('id')
            ->get(['id', 'status', 'period_start_at', 'period_end_at', 'source_cutoff_at', 'completed_at', 'timezone', 'stats']);

        foreach ($segments as $segment) {
            $run = $runs->first(fn (object $candidate): bool => $this->syncRunCoversSegment($candidate, $segment));
            if ($run === null) {
                return ['available' => false, 'partial' => false, 'reason' => 'No existe una ejecución de plataforma que cubra el período solicitado.', 'synced_at' => null, 'run_ids' => [], 'available_accounts' => [], 'available_accounts_by_month' => [], 'missing_accounts' => $accountIds, 'filter_rows' => $runs->isNotEmpty()];
            }
            if ($run->status !== 'completed' || $run->completed_at === null) {
                return ['available' => false, 'partial' => false, 'reason' => 'La última ejecución de plataforma que cubre el período no terminó correctamente.', 'synced_at' => null, 'run_ids' => [], 'available_accounts' => [], 'available_accounts_by_month' => [], 'missing_accounts' => $accountIds, 'filter_rows' => true];
            }

            $runStats = is_string($run->stats ?? null) ? json_decode($run->stats, true) : $run->stats;
            $runAccounts = is_array($runStats) && is_array($runStats['account_ids'] ?? null)
                ? array_values(array_unique(array_map('strval', $runStats['account_ids'])))
                : [];
            $missingRunAccounts = array_values(array_diff($accountIds, $runAccounts));
            if ($missingRunAccounts !== []) {
                $coverageReasons[] = sprintf(
                    'La ejecución %s no contiene una relación auditable de cuentas para %s; faltan %s y no se certifica cobertura histórica.',
                    (string) $run->id,
                    $platform,
                    implode(', ', $missingRunAccounts),
                );
            }

            $coveredAccounts = $runAccounts === [] ? [] : DB::table('campaign_platform_daily_metrics')
                ->where('platform', $platform)
                ->whereIn('account_id', array_values(array_intersect($accountIds, $runAccounts)))
                ->where('metric_date', '>=', $segment['start'])
                ->where('metric_date', '<', $segment['end_exclusive'])
                ->distinct()
                ->pluck('account_id')
                ->map(static fn ($accountId): string => (string) $accountId)
                ->all();
            $coveredBySegment[] = [
                'month' => CarbonImmutable::parse($segment['start'])->startOfMonth()->toDateString(),
                'accounts' => array_values(array_unique(array_map('strval', $coveredAccounts))),
            ];
            $segmentMissingAccounts = array_values(array_diff($accountIds, $coveredAccounts));
            if ($segmentMissingAccounts !== []) {
                $coverageReasons[] = sprintf(
                    'La ejecución %s cubre %s, pero no contiene filas para la cuenta %s en el período solicitado.',
                    (string) $run->id,
                    $platform,
                    implode(', ', $segmentMissingAccounts),
                );
            }

            $runIds[] = (int) $run->id;
            $syncedAt = $this->reportDateTime($run->source_cutoff_at ?? $run->completed_at);
            if ($syncedAt !== null && ($latest === null || $syncedAt->greaterThan($latest))) {
                $latest = $syncedAt;
            }
        }

        $availableAccountsByMonth = [];
        foreach ($coveredBySegment as $coverage) {
            $availableAccountsByMonth[$coverage['month']] = $coverage['accounts'];
        }
        $availableAccounts = array_values(array_unique(array_merge(...array_values($availableAccountsByMonth ?: [[]]))));
        $missingAccounts = array_values(array_diff($accountIds, $availableAccounts));
        $partial = $availableAccounts !== [] && (count($availableAccountsByMonth) !== count($segments) || $missingAccounts !== []);

        return [
            'available' => ! $partial && count($availableAccountsByMonth) === count($segments) && $missingAccounts === [],
            'partial' => $partial,
            'reason' => $partial
                ? sprintf('Cobertura parcial de %s: disponibles %s; faltan %s. Las cuentas sin evidencia no se representan como inversión cero.', $platform, implode(', ', $availableAccounts), implode(', ', $missingAccounts))
                : ($availableAccounts === [] ? ($coverageReasons[0] ?? 'No existe cobertura auditable para las cuentas solicitadas.') : null),
            'synced_at' => $latest,
            'run_ids' => array_values(array_unique($runIds)),
            'available_accounts' => $availableAccounts,
            'available_accounts_by_month' => $availableAccountsByMonth,
            'missing_accounts' => $missingAccounts,
            'filter_rows' => $partial || $availableAccounts === [],
        ];
    }

    private function syncRunCoversSegment(object $run, array $segment): bool
    {
        foreach ($this->syncRunCoverageRanges($run) as $range) {
            if ($range['start'] <= $segment['start'] && $range['end_exclusive'] >= $segment['end_exclusive']) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, array{start:string, end_exclusive:string}> */
    private function syncRunCoverageRanges(object $run): array
    {
        $stats = is_string($run->stats ?? null) ? json_decode($run->stats, true) : $run->stats;
        $hasExplicitCoverage = is_array($stats)
            && (array_key_exists('range_start', $stats) || array_key_exists('range_end_exclusive', $stats));
        if ($hasExplicitCoverage) {
            if ($this->validCoverageDate($stats['range_start'] ?? null)
                && $this->validCoverageDate($stats['range_end_exclusive'] ?? null)
                && $stats['range_start'] < $stats['range_end_exclusive']) {
                return [['start' => $stats['range_start'], 'end_exclusive' => $stats['range_end_exclusive']]];
            }

            // Explicit provider-day evidence is authoritative. A malformed or partial
            // declaration must not be widened with the legacy timestamp fallback.
            return [];
        }

        if (! is_string($run->period_start_at ?? null) || ! is_string($run->period_end_at ?? null)) {
            return [];
        }

        // Economic campaign commands have always registered Europe/Madrid as their
        // provider-day timezone. Their old DATETIME values were persisted either as
        // Madrid civil time or as UTC instants. Both encodings are accepted only when
        // exactly one validates as whole provider days; no candidate may broaden
        // coverage merely because it happens to cover the requested dashboard range.
        if (($run->timezone ?? self::REPORT_TIMEZONE) !== self::REPORT_TIMEZONE) {
            return [];
        }

        $ranges = array_values(array_unique(array_filter([
            $this->legacyCoverageRange($run->period_start_at, $run->period_end_at, self::REPORT_TIMEZONE),
            $this->legacyCoverageRange($run->period_start_at, $run->period_end_at, 'UTC'),
        ]), SORT_REGULAR));

        return count($ranges) === 1 ? $ranges : [];
    }

    /** @return array{start:string, end_exclusive:string}|null */
    private function legacyCoverageRange(string $rawStart, string $rawEnd, string $storageTimezone): ?array
    {
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $rawStart, $storageTimezone);
            $end = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $rawEnd, $storageTimezone);
            if ($start->format('Y-m-d H:i:s') !== $rawStart || $end->format('Y-m-d H:i:s') !== $rawEnd) {
                return null;
            }
            if ($storageTimezone === 'UTC') {
                $start = $start->setTimezone(self::REPORT_TIMEZONE);
                $end = $end->setTimezone(self::REPORT_TIMEZONE);
            }
            if (! $start->isStartOfDay() || ! $end->isStartOfDay() || ! $start->lessThan($end)) {
                return null;
            }

            return ['start' => $start->toDateString(), 'end_exclusive' => $end->toDateString()];
        } catch (Throwable) {
            return null;
        }
    }

    private function validCoverageDate(mixed $date): bool
    {
        return is_string($date)
            && preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $date) === 1
            && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    private function snapshotRowMatchesMetricFilters(array $row, array $filters): bool
    {
        if (! CampaignBusinessScope::matches($filters['business_scope'], $row['platform'] ?? null, $row['account_id'] ?? null)) {
            return false;
        }

        if (filled($filters['campaign_source_type'] ?? null) && $filters['campaign_source_type'] !== 'platform_campaign') {
            return false;
        }

        foreach (['platform', 'account_id', 'campaign_id'] as $field) {
            if (filled($filters[$field] ?? null) && (string) ($row[$field] ?? '') !== (string) $filters[$field]) {
                return false;
            }
        }

        $campaignNames = $filters['campaign_name'] ?? [];
        if (is_array($campaignNames) && $campaignNames !== [] && ! in_array($row['campaign_name'] ?? null, $campaignNames, true)) {
            return false;
        }
        if (! is_array($campaignNames) && filled($campaignNames) && (string) ($row['campaign_name'] ?? '') !== (string) $campaignNames) {
            return false;
        }

        if (filled($filters['search'] ?? null)) {
            $haystack = mb_strtolower(implode(' ', [(string) ($row['campaign_id'] ?? ''), (string) ($row['campaign_name'] ?? '')]));
            if (! str_contains($haystack, mb_strtolower((string) $filters['search']))) {
                return false;
            }
        }

        return true;
    }

    private function attributionRows(array $filters, array $period): array
    {
        $resolvedAccountSql = ($filters['business_scope_explicit'] ?? false)
            ? 'COALESCE(cla.account_id, ca.account_id)'
            : 'NULL';
        $query = DB::table('campaign_lead_attributions as cla')
            ->leftJoinSub($this->canonicalCampaignAttributionSubquery(), 'ca', function ($join): void {
                $join->on('ca.interest_id', '=', 'cla.interest_id')
                    ->on('ca.platform', '=', 'cla.platform');
            })
            ->leftJoin('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at']);
        $query->where('cla.is_ambiguous', false)
            ->where(function ($query): void {
                $query->whereNull('cla.campaign_source_type')
                    ->orWhere('cla.campaign_source_type', '<>', 'excluded_campaign');
            });

        $this->applyLeadAttributionFilters($query, $filters, 'cla');
        $this->applyBusinessScopeFilter($query, $filters, 'cla', 'ca');
        // Filter individual attributions before grouping: MIN(campaign_type)
        // cannot represent a campaign with both sale and appraisal interests.
        $this->applyCampaignContextFilter($query, $filters, 'cla');

        $reportableOpportunity = $this->reportableOpportunitySql('so');

        return $query
            ->select([
                'cla.platform',
                DB::raw("{$resolvedAccountSql} as account_id"),
                DB::raw('MIN(COALESCE(cla.account_id, ca.account_id)) as coverage_account_id'),
                DB::raw('SUBSTR(cla.interest_functional_created_at, 1, 7) as coverage_year_month'),
                'cla.campaign_id',
                'cla.campaign_name',
                DB::raw('MIN(cla.campaign_source_type) as campaign_source_type'),
                DB::raw('MIN(cla.source_acquired) as source_acquired'),
                DB::raw('MIN(cla.medium_acquired) as medium_acquired'),
                DB::raw('MIN(cla.campaign_acquired) as campaign_acquired'),
                DB::raw('MIN(cla.source_campaign_name) as source_campaign_name'),
                DB::raw('MIN(cla.campaign_type) as campaign_type'),
                DB::raw('MIN(cla.acquired_id) as acquired_id'),
                DB::raw('MIN(cla.content_acquired) as content_acquired'),
                DB::raw("MIN(CASE WHEN cla.has_opportunity = 1 AND {$reportableOpportunity} THEN 'Cruzada por ID' ELSE 'Sin Interests Salesforce' END) as match_status"),
                DB::raw('COUNT(DISTINCT cla.interest_id) as leads_salesforce'),
                DB::raw("COUNT(DISTINCT CASE WHEN cla.has_opportunity = 1 AND {$reportableOpportunity} THEN cla.opportunity_id END) as opportunities"),
                DB::raw("COUNT(DISTINCT CASE WHEN cla.has_reservation = 1 AND {$reportableOpportunity} THEN cla.opportunity_id END) as reservations"),
                DB::raw("COUNT(DISTINCT CASE WHEN cla.has_reservation = 1 AND {$reportableOpportunity} AND (COALESCE(cla.campaign_type, '') = 'tasacion' OR cla.has_sale = 0) THEN cla.opportunity_id END) as live_reservations"),
                DB::raw("COUNT(DISTINCT CASE WHEN cla.has_reservation = 1 AND {$reportableOpportunity} AND COALESCE(cla.campaign_type, '') <> 'tasacion' AND cla.has_sale = 1 THEN cla.opportunity_id END) as fallen_reservations"),
                DB::raw("COUNT(DISTINCT CASE WHEN cla.has_sale = 1 AND {$reportableOpportunity} AND COALESCE(cla.campaign_type, '') <> 'tasacion' THEN cla.opportunity_id END) as sales"),
                DB::raw("SUM(CASE WHEN cla.has_sale = 1 AND {$reportableOpportunity} AND COALESCE(cla.campaign_type, '') <> 'tasacion' THEN COALESCE(cla.sold_amount, CASE WHEN COALESCE(so.opo_for_importe_total, 0) > 0 THEN so.opo_for_importe_total ELSE NULL END) ELSE 0 END) as sale_amount"),
                DB::raw("COUNT(DISTINCT CASE WHEN cla.has_sale = 1 AND {$reportableOpportunity} AND COALESCE(cla.campaign_type, '') <> 'tasacion' AND (cla.sold_amount IS NOT NULL OR COALESCE(so.opo_for_importe_total, 0) > 0) THEN cla.opportunity_id END) as sale_amount_rows"),
                DB::raw("COUNT(DISTINCT CASE WHEN cla.has_opportunity = 1 AND {$reportableOpportunity} AND cla.campaign_type = 'tasacion' THEN cla.opportunity_id END) as appraisals_generated"),
                DB::raw("COUNT(DISTINCT CASE WHEN cla.has_purchase = 1 AND {$reportableOpportunity} AND cla.campaign_type = 'tasacion' THEN cla.opportunity_id END) as purchases"),
                DB::raw("SUM(CASE WHEN cla.has_purchase = 1 AND {$reportableOpportunity} AND cla.campaign_type = 'tasacion' THEN ABS(COALESCE(so.opo_for_importe_total, 0)) ELSE 0 END) as appraisal_amount"),
                DB::raw("COUNT(DISTINCT CASE WHEN cla.has_purchase = 1 AND {$reportableOpportunity} AND cla.campaign_type = 'tasacion' AND so.opo_for_importe_total IS NOT NULL THEN cla.opportunity_id END) as appraisal_amount_rows"),
                DB::raw('MIN(cla.interest_status) as interest_status'),
                DB::raw('MIN(cla.interest_origin_delegation) as interest_origin_delegation'),
                DB::raw('MIN(cla.interest_origin_zone) as interest_origin_zone'),
                DB::raw('MIN(cla.commercial_user_id) as commercial_user_id'),
                DB::raw('MIN(cla.commercial_user_name) as commercial_user_name'),
                DB::raw('MIN(cla.vehicle_interest) as vehicle_interest'),
            ])
            ->groupBy('cla.platform', 'cla.campaign_id', 'cla.campaign_name')
            ->groupByRaw('SUBSTR(cla.interest_functional_created_at, 1, 7)')
            ->when($filters['business_scope_explicit'] ?? false, fn ($builder) => $builder->groupByRaw('COALESCE(cla.account_id, ca.account_id)'))
            ->get()
            ->map(function ($row): array {
                $row = $this->normalizeDashboardRow((array) $row);
                $row['_coverage_month'] = filled($row['coverage_year_month'] ?? null) ? $row['coverage_year_month'].'-01' : null;

                return $row;
            })
            ->filter(fn (array $row): bool => $this->includeCampaignForContext($row, $filters))
            ->values()
            ->all();
    }

    private function mergeRows(array $metricRows, array $attributionRows, array $filters): array
    {
        $rows = [];
        $metricAccounts = [];
        $hasAttributionSpecificFilters = $this->hasAttributionSpecificFilters($filters);

        foreach ($metricRows as $row) {
            if ($hasAttributionSpecificFilters) {
                continue;
            }

            $key = $this->rowKey($row, (bool) ($filters['business_scope_explicit'] ?? false));
            $rows[$key] ??= $this->emptyCampaignRow($row);
            // Track only advertising contributions, not account-less Salesforce attribution.
            try {
                $account = CampaignCurrentStatusService::identifier($row['account_id'] ?? null, $row['platform'], true);
            } catch (\RuntimeException) {
                $account = 'unknown';
            }
            $metricAccounts[$key][$account] = true;
            $rows[$key]['current_status'] = ['identity_ambiguous' => count($metricAccounts[$key]) > 1];
            $rows[$key]['account_name'] = $row['account_name'];
            $rows[$key]['campaign_status'] = $row['campaign_status'] ?? null;
            $rows[$key]['campaign_effective_status'] = $row['campaign_effective_status'] ?? null;
            $rows[$key]['campaign_start_date'] = $row['campaign_start_date'] ?? null;
            $rows[$key]['campaign_end_date'] = $row['campaign_end_date'] ?? null;
            $rows[$key]['advertising_channel_type'] = $row['advertising_channel_type'] ?? null;
            $rows[$key]['advertising_channel_sub_type'] = $row['advertising_channel_sub_type'] ?? null;
            $rows[$key]['last_spend_date'] = $row['last_spend_date'] ?? null;
            $rows[$key]['campaign_status_label'] = $this->campaignStatusLabel($rows[$key]);
            $rows[$key]['campaign_type'] = $this->campaignType($rows[$key]);
            $rows[$key]['spend'] = round((float) $rows[$key]['spend'] + (float) $row['spend'], 2);
            $rows[$key]['impressions'] += (int) $row['impressions'];
            $rows[$key]['clicks'] += (int) $row['clicks'];

            if ((int) $row['platform_leads_rows'] > 0) {
                $rows[$key]['platform_leads'] = (int) ($rows[$key]['platform_leads'] ?? 0) + (int) $row['platform_leads'];
            }

            $rows[$key]['platform_conversions'] = (float) ($rows[$key]['platform_conversions'] ?? 0) + (float) $row['platform_conversions'];
            $rows[$key]['match_status'] = 'Sin Interests Salesforce';
            $rows[$key]['campaign_source_type'] = 'platform_campaign';
        }

        foreach ($attributionRows as $row) {
            $key = $this->rowKey($row, (bool) ($filters['business_scope_explicit'] ?? false));
            $rows[$key] ??= $this->emptyCampaignRow($row);

            $rows[$key]['source_acquired'] = $row['source_acquired'];
            $rows[$key]['medium_acquired'] = $row['medium_acquired'];
            $rows[$key]['campaign_acquired'] = $row['campaign_acquired'];
            $rows[$key]['source_campaign_name'] = $row['source_campaign_name'] ?? $row['campaign_acquired'];
            $rows[$key]['acquired_id'] = $row['acquired_id'] ?? null;
            $rows[$key]['content_acquired'] = $row['content_acquired'] ?? null;
            $rows[$key]['campaign_source_type'] = $this->deriveSourceType($row);
            $rows[$key]['match_status'] = $row['match_status'] ?: ($rows[$key]['campaign_source_type'] === 'salesforce_origin' ? 'Procedencia Salesforce' : 'Sin inversion asociada');
            $rows[$key]['campaign_type'] = $row['campaign_type'] ?? $this->campaignType($rows[$key]);
            $rows[$key]['leads_salesforce'] = (int) $row['leads_salesforce'];
            $rows[$key]['opportunities'] = (int) $row['opportunities'];
            if ($rows[$key]['campaign_source_type'] === 'salesforce_campaign_without_spend') {
                $rows[$key] = array_merge($rows[$key], $this->salesforceOnlyNotApplicableMetrics());

                continue;
            }

            $rows[$key]['reservations'] = (int) $row['reservations'];
            $rows[$key]['live_reservations'] = (int) $row['live_reservations'];
            $rows[$key]['fallen_reservations'] = (int) $row['fallen_reservations'];
            $rows[$key]['sales'] = (int) $row['sales'];
            $rows[$key]['sale_amount'] = (int) $row['sale_amount_rows'] > 0 ? (float) $row['sale_amount'] : null;
            $rows[$key]['appraisals_generated'] = (int) $row['appraisals_generated'];
            $rows[$key]['purchases'] = (int) $row['purchases'];
            $rows[$key]['appraisal_amount'] = (int) $row['appraisal_amount_rows'] > 0 ? (float) $row['appraisal_amount'] : null;
        }

        return array_values(array_map(function (array $row) use ($filters): array {
            $row = $this->withDerivedState($this->withRatios($row));
            $row = $this->applyBusinessScopeCapabilities($row, $filters['business_scope']);
            $rowScope = $filters['business_scope'] === CampaignBusinessScope::CONSOLIDATED
                ? CampaignBusinessScope::scopeFor($row['platform'] ?? null, $row['account_id'] ?? null)
                : $filters['business_scope'];
            $row['business_scope'] = $rowScope ?? $filters['business_scope'];
            $row['business_scope_label'] = CampaignBusinessScope::label($row['business_scope']);

            return $row;
        }, $rows));
    }

    private function emptyCampaignRow(array $source): array
    {
        return [
            'platform' => $source['platform'] ?? 'unknown',
            'account_id' => $source['account_id'] ?? null,
            'account_name' => $source['account_name'] ?? null,
            'source_acquired' => $source['source_acquired'] ?? null,
            'medium_acquired' => $source['medium_acquired'] ?? null,
            'campaign_acquired' => $source['campaign_acquired'] ?? null,
            'source_campaign_name' => $source['source_campaign_name'] ?? ($source['campaign_acquired'] ?? null),
            'acquired_id' => $source['acquired_id'] ?? null,
            'content_acquired' => $source['content_acquired'] ?? null,
            'campaign_id' => $source['campaign_id'] ?? null,
            'campaign_name' => $source['campaign_name'] ?? null,
            'campaign_status' => $source['campaign_status'] ?? null,
            'campaign_effective_status' => $source['campaign_effective_status'] ?? null,
            'campaign_start_date' => $source['campaign_start_date'] ?? null,
            'campaign_end_date' => $source['campaign_end_date'] ?? null,
            'advertising_channel_type' => $source['advertising_channel_type'] ?? null,
            'advertising_channel_sub_type' => $source['advertising_channel_sub_type'] ?? null,
            'last_spend_date' => $source['last_spend_date'] ?? null,
            'campaign_type' => $this->campaignType($source),
            'campaign_status_label' => null,
            'match_status' => $source['match_status'] ?? null,
            'campaign_source_type' => $source['campaign_source_type'] ?? null,
            'spend' => 0.0,
            'impressions' => 0,
            'clicks' => 0,
            'platform_leads' => null,
            'platform_conversions' => null,
            'leads_salesforce' => 0,
            'opportunities' => 0,
            'reservations' => 0,
            'live_reservations' => 0,
            'fallen_reservations' => 0,
            'sales' => 0,
            'sale_amount' => null,
            'appraisals_generated' => 0,
            'purchases' => 0,
            'appraisal_amount' => null,
        ];
    }

    private function withRatios(array $row): array
    {
        // Compatibility: leads_salesforce remains part of the public payload,
        // but from ROT-4 onward its value is the number of Interests.
        $row['interests_salesforce'] = (int) ($row['leads_salesforce'] ?? 0);

        if ($this->deriveSourceType($row) === 'salesforce_campaign_without_spend') {
            return array_merge($row, $this->salesforceOnlyNotApplicableMetrics(), [
                'lead_to_opportunity' => $this->divide($row['opportunities'], $row['leads_salesforce']),
            ]);
        }

        $saleAmount = $row['sale_amount'];
        $spend = (float) $row['spend'];

        return array_merge($row, [
            'ctr' => $this->divide($row['clicks'], $row['impressions']),
            'cpc' => $this->divide($spend, $row['clicks']),
            'cost_per_lead' => $this->divide($spend, $row['leads_salesforce']),
            'cost_per_opportunity' => $this->divide($spend, $row['opportunities']),
            'cost_per_reservation' => $this->divide($spend, $row['reservations']),
            'cost_per_sale' => $this->divide($spend, $row['sales']),
            'roas' => $saleAmount !== null ? $this->divide($saleAmount, $spend) : null,
            'estimated_roi' => $saleAmount !== null ? $this->divide($saleAmount - $spend, $spend) : null,
            'cost_per_appraisal' => $this->divide($spend, $row['appraisals_generated'] ?? 0),
            'cost_per_purchase' => $this->divide($spend, $row['purchases'] ?? 0),
            'result_count' => $this->resultCountForRow($row),
            'cost_per_result' => $this->costPerResultForRow($row),
            'click_to_lead_salesforce' => $this->divide($row['leads_salesforce'], $row['clicks']),
            'click_to_lead_platform' => $row['platform_leads'] !== null ? $this->divide($row['platform_leads'], $row['clicks']) : null,
            'lead_to_opportunity' => $this->divide($row['opportunities'], $row['leads_salesforce']),
            'opportunity_to_reservation' => $this->divide($row['reservations'], $row['opportunities']),
            'reservation_to_sale' => $this->divide($row['sales'], $row['reservations']),
            'lead_to_sale' => $this->divide($row['sales'], $row['leads_salesforce']),
            'lead_to_purchase' => $this->divide($row['purchases'] ?? 0, $row['leads_salesforce']),
            'opportunity_to_purchase' => $this->divide($row['purchases'] ?? 0, $row['opportunities']),
        ]);
    }

    /** Keep acquisition reporting honest for scopes without certified commercial contracts. */
    private function applyBusinessScopeCapabilities(array $row, string $businessScope): array
    {
        if (CampaignBusinessScope::hasCommercialMetrics($businessScope)) {
            return $row;
        }

        foreach ([
            'opportunities', 'reservations', 'live_reservations', 'fallen_reservations', 'sales', 'sale_amount',
            'appraisals_generated', 'purchases', 'appraisal_amount', 'cost_per_opportunity', 'cost_per_reservation',
            'cost_per_sale', 'cost_per_appraisal', 'cost_per_purchase', 'roas', 'estimated_roi',
            'lead_to_opportunity', 'opportunity_to_reservation', 'reservation_to_sale', 'lead_to_sale',
            'lead_to_purchase', 'opportunity_to_purchase', 'result_count', 'cost_per_result',
        ] as $field) {
            $row[$field] = null;
        }

        return $row;
    }

    private function salesforceOnlyNotApplicableMetrics(): array
    {
        return array_fill_keys([
            'spend', 'impressions', 'clicks', 'platform_leads', 'platform_conversions',
            'reservations', 'live_reservations', 'fallen_reservations', 'sales', 'sale_amount',
            'appraisals_generated', 'purchases', 'appraisal_amount', 'ctr', 'cpc',
            'cost_per_lead', 'cost_per_opportunity', 'cost_per_reservation', 'cost_per_sale',
            'cost_per_appraisal', 'cost_per_purchase', 'roas', 'estimated_roi', 'result_count',
            'cost_per_result', 'click_to_lead_salesforce', 'click_to_lead_platform',
            'opportunity_to_reservation', 'reservation_to_sale', 'lead_to_sale',
            'lead_to_purchase', 'opportunity_to_purchase',
        ], null);
    }

    private function withDerivedState(array $row): array
    {
        $spend = (float) ($row['spend'] ?? 0);
        $leads = (int) ($row['leads_salesforce'] ?? 0);
        $status = $row['match_status'] ?? null;
        $sourceType = $this->deriveSourceType($row);

        if ($spend > 0 && $leads === 0) {
            $status = 'Sin Interests Salesforce';
        } elseif ($sourceType === 'salesforce_origin') {
            $status = 'Procedencia Salesforce';
        } elseif ($leads > 0 && $spend <= 0.0) {
            $status = 'Sin inversion asociada';
        } elseif ($status === null && $leads > 0) {
            $status = 'Cruzada';
        }

        $row['match_status'] = $status ?? 'Sin datos';
        $row['campaign_source_type'] = $sourceType;
        $row['campaign_source_type_label'] = $this->sourceTypeLabel($sourceType);
        $row['display_campaign'] = $this->displayCampaign($row);

        return $row;
    }

    private function deriveSourceType(array|object $row): string
    {
        $sourceType = data_get($row, 'campaign_source_type');

        if (in_array($sourceType, ['platform_campaign', 'salesforce_campaign_without_spend', 'salesforce_origin'], true)) {
            return $sourceType;
        }

        if ((string) data_get($row, 'platform') !== 'salesforce') {
            return 'platform_campaign';
        }

        if ($this->normalizer->isValidAttributionValue(data_get($row, 'campaign_acquired'))) {
            return 'salesforce_campaign_without_spend';
        }

        return 'salesforce_origin';
    }

    private function sourceTypeLabel(string $sourceType): string
    {
        return match ($sourceType) {
            'platform_campaign' => 'Campana plataforma',
            'salesforce_campaign_without_spend' => 'Campana Salesforce sin inversion',
            'salesforce_origin' => 'Procedencia Salesforce',
            default => 'Sin clasificar',
        };
    }

    private function includeCampaignForContext(array $row, array $filters): bool
    {
        if ($this->campaignTypeResolver->excludedReasonForIdentity(
            $row['source_campaign_name'] ?? ($row['campaign_name'] ?? null),
            $row['platform'] ?? null,
            $row['account_id'] ?? null,
        ) !== null) {
            return false;
        }

        $context = $filters['context'] ?? 'all';
        $rowType = $this->campaignType($row);

        if (in_array($context, ['all', 'todas', '', null], true)) {
            return true;
        }

        if ($context === 'venta') {
            return in_array($rowType, ['venta', 'exposicion', 'branding', 'otros'], true);
        }

        if ($context === 'ventas') {
            return $rowType === 'venta';
        }

        return $rowType === $context;
    }

    private function campaignType(array $row): string
    {
        if (in_array(($row['campaign_type'] ?? null), ['venta', 'tasacion', 'exposicion', 'branding', 'otros'], true)) {
            return (string) $row['campaign_type'];
        }

        $sourceCampaignName = $row['source_campaign_name'] ?? $row['campaign_acquired'] ?? null;

        if (filled($sourceCampaignName)) {
            $sourceType = $this->campaignTypeResolver->sourceCampaignTypeForIdentity(
                $sourceCampaignName,
                $row['platform'] ?? null,
                $row['account_id'] ?? null,
            );

            if ($sourceType !== null) {
                return $sourceType;
            }
        }

        return $this->campaignTypeResolver->typeFor(
            $row['platform'] ?? null,
            $row['campaign_id'] ?? null,
            $row['campaign_name'] ?? null,
        );
    }

    private function normalizeDashboardRow(array $row): array
    {
        $platform = $row['platform'] ?? null;
        $campaignName = $row['campaign_name'] ?? null;
        $sourceCampaignName = $row['source_campaign_name'] ?? ($row['campaign_acquired'] ?? null);

        if (
            $this->campaignTypeResolver->isMetaInstantFormsCampaign($platform, $campaignName)
            || $this->campaignTypeResolver->isMetaDirectFormCampaignName($sourceCampaignName)
        ) {
            $row['platform'] = 'meta';
            $row['campaign_id'] = $this->campaignTypeResolver->metaDirectFormCampaignId();
            $row['campaign_name'] = $this->campaignTypeResolver->metaDirectFormCampaignName();
            $row['source_campaign_name'] = $this->campaignTypeResolver->metaDirectFormCampaignName();
            $row['campaign_acquired'] = $this->campaignTypeResolver->metaDirectFormCampaignName();
            $row['campaign_type'] = 'venta';
        }

        return $row;
    }

    private function campaignStatusLabel(array $row): string
    {
        return $this->campaignIsActive($row) ? 'Activa' : 'Inactiva';
    }

    private function campaignIsActive(array $row): bool
    {
        $platform = (string) ($row['platform'] ?? '');
        $status = mb_strtoupper((string) ($row['campaign_status'] ?? ''));
        $effectiveStatus = mb_strtoupper((string) ($row['campaign_effective_status'] ?? ''));

        if ($status === '' && $effectiveStatus === '' && (int) ($row['leads_salesforce'] ?? 0) > 0) {
            return true;
        }

        return match ($platform) {
            'google_ads' => $status === 'ENABLED',
            'meta' => $effectiveStatus === 'ACTIVE',
            default => false,
        };
    }

    private function recordTypeSql(): string
    {
        return "LOWER(COALESCE(so.record_type_name, ''))";
    }

    private function isSaleAttributionRow(object $row): bool
    {
        return (bool) ($row->has_sale ?? false) && ($row->campaign_type ?? null) !== 'tasacion';
    }

    private function isPurchaseAttributionRow(object $row): bool
    {
        return (bool) ($row->has_purchase ?? false) && ($row->campaign_type ?? null) === 'tasacion';
    }

    private function resolveAuditMetric(?string $metric, ?string $context): string
    {
        $metric = $this->normalizer->key($metric);

        if (in_array($metric, [
            'leads_salesforce',
            'opportunities',
            'reservations',
            'live_reservations',
            'fallen_reservations',
            'sales',
            'appraisals_generated',
            'purchases',
            'result_count',
        ], true)) {
            return $metric;
        }

        return match ($this->normalizeContext($context)) {
            'venta' => 'sales',
            'tasacion' => 'purchases',
            'exposicion' => 'opportunities',
            'branding' => 'leads_salesforce',
            default => 'result_count',
        };
    }

    private function auditMetricLabel(string $metric): string
    {
        return match ($metric) {
            'leads_salesforce' => 'Intereses Salesforce',
            'opportunities' => 'Oportunidades',
            'reservations' => 'Reservas',
            'live_reservations' => 'Reservas vivas',
            'fallen_reservations' => 'Reservas caídas',
            'sales' => 'Ventas',
            'appraisals_generated' => 'Tasaciones generadas',
            'purchases' => 'Compras',
            default => 'Resultados',
        };
    }

    private function qualifiesAuditMetric(object $row, string $metric): bool
    {
        if ($metric !== 'leads_salesforce' && $this->isConfirmedDeletedOpportunityRow($row)) {
            return false;
        }

        return match ($metric) {
            'leads_salesforce' => filled($row->interest_id),
            'opportunities' => filled($row->opportunity_id) && (bool) $row->has_opportunity,
            'reservations' => filled($row->opportunity_id) && (bool) $row->has_reservation,
            'live_reservations' => filled($row->opportunity_id)
                && (bool) $row->has_reservation
                && (($row->campaign_type ?? null) === 'tasacion' || ! $this->isSaleAttributionRow($row)),
            'fallen_reservations' => filled($row->opportunity_id)
                && (bool) $row->has_reservation
                && ($row->campaign_type ?? null) !== 'tasacion'
                && $this->isSaleAttributionRow($row),
            'sales' => filled($row->opportunity_id) && $this->isSaleAttributionRow($row),
            'appraisals_generated' => filled($row->opportunity_id)
                && (bool) $row->has_opportunity
                && ($row->campaign_type ?? null) === 'tasacion',
            'purchases' => filled($row->opportunity_id) && $this->isPurchaseAttributionRow($row),
            'result_count' => filled($row->opportunity_id)
                && ($this->isSaleAttributionRow($row) || $this->isPurchaseAttributionRow($row)),
            default => false,
        };
    }

    private function auditEntityKey(object $row, string $metric): ?string
    {
        if ($metric === 'leads_salesforce') {
            return filled($row->interest_id) ? (string) $row->interest_id : null;
        }

        return filled($row->opportunity_id) ? (string) $row->opportunity_id : null;
    }

    private function emptyAuditRow(string $metric, string $entityId, int $firstAttributionId): array
    {
        return [
            'metric' => $metric,
            'metric_label' => $this->auditMetricLabel($metric),
            'entity_type' => $metric === 'leads_salesforce' ? 'interest' : 'opportunity',
            'entity_id' => $entityId,
            'first_attribution_id' => $firstAttributionId,
            'interest_ids' => [],
            'interest_functional_created_ats' => [],
            'interest_statuses' => [],
            'interest_types' => [],
            'interest_sources' => [],
            'interest_original_sources' => [],
            'interest_mediums' => [],
            'interest_channels' => [],
            'interest_utm_terms' => [],
            'interest_owner_ids' => [],
            'interest_owner_names' => [],
            'interest_lifecycle' => [],
            'interest_sync_run_ids' => [],
            'interest_sync_cutoffs' => [],
            'opportunity_relationship_statuses' => [],
            'opportunity_ids' => [],
            'opportunity_created_dates' => [],
            'opportunity_close_dates' => [],
            'cv_signed_dates' => [],
            'opportunity_record_types' => [],
            'opportunity_stages' => [],
            'opportunity_owner_ids' => [],
            'opportunity_owner_names' => [],
            'account_ids' => [],
            'opportunity_portals' => [],
            'opportunity_sources' => [],
            'platforms' => [],
            'campaign_ids' => [],
            'campaign_names' => [],
            'source_campaign_names' => [],
            'source_acquired_values' => [],
            'medium_acquired_values' => [],
            'campaign_acquired_values' => [],
            'acquired_ids' => [],
            'content_acquired_values' => [],
            'commercial_user_ids' => [],
            'commercial_user_names' => [],
            'interest_origin_delegations' => [],
            'interest_origin_zones' => [],
            'vehicle_interests' => [],
            'sale_amounts' => [],
            'purchase_amounts' => [],
            'metric_dates' => [],
        ];
    }

    private function accumulateAuditRow(array &$item, object $row): void
    {
        $this->pushAuditValue($item['interest_ids'], $row->interest_id);
        $this->pushAuditValue($item['interest_functional_created_ats'], $this->auditDate($row->interest_functional_created_at));
        $this->pushAuditValue($item['interest_statuses'], $row->interest_status);
        $this->pushAuditValue($item['interest_types'], $row->interest_type);
        $this->pushAuditValue($item['interest_sources'], $row->interest_source);
        $this->pushAuditValue($item['interest_original_sources'], $row->interest_original_source);
        $this->pushAuditValue($item['interest_mediums'], $row->interest_medium);
        $this->pushAuditValue($item['interest_channels'], $row->interest_channel);
        $this->pushAuditValue($item['interest_utm_terms'], $row->interest_utm_term);
        $this->pushAuditValue($item['interest_owner_ids'], $row->interest_owner_id);
        $this->pushAuditValue($item['interest_owner_names'], $row->interest_owner_name);
        $this->pushAuditValue($item['interest_lifecycle'], (bool) $row->interest_is_deleted ? 'deleted' : 'active');
        $this->pushAuditValue($item['interest_sync_run_ids'], $row->interest_sync_run_id);
        $this->pushAuditValue($item['interest_sync_cutoffs'], $row->interest_sync_cutoff_at);
        $this->pushAuditValue($item['opportunity_relationship_statuses'], $row->opportunity_relationship_status);

        $this->pushAuditValue($item['opportunity_ids'], $row->opportunity_id);
        $this->pushAuditValue($item['opportunity_created_dates'], $this->auditDate($row->opportunity_created_date));
        $this->pushAuditValue($item['opportunity_close_dates'], $this->auditDate($row->opportunity_close_date));
        $this->pushAuditValue($item['cv_signed_dates'], $this->auditDate($row->cv_signed_date));
        $this->pushAuditValue($item['opportunity_record_types'], $row->record_type_name);
        $this->pushAuditValue($item['opportunity_stages'], $row->stage_name);
        $this->pushAuditValue($item['opportunity_owner_ids'], $row->opportunity_owner_id);
        $this->pushAuditValue($item['opportunity_owner_names'], $row->opportunity_owner_name);
        $this->pushAuditValue($item['account_ids'], $row->account_id);
        $this->pushAuditValue($item['opportunity_portals'], $row->opportunity_portal_resolved ?: $row->opportunity_portal_original);
        $this->pushAuditValue($item['opportunity_sources'], $row->opportunity_source_normalized ?: $row->opportunity_source_raw);

        $this->pushAuditValue($item['platforms'], $row->platform);
        $this->pushAuditValue($item['campaign_ids'], $row->campaign_id);
        $this->pushAuditValue($item['campaign_names'], $row->campaign_name);
        $this->pushAuditValue($item['source_campaign_names'], $row->source_campaign_name);
        $this->pushAuditValue($item['source_acquired_values'], $row->source_acquired);
        $this->pushAuditValue($item['medium_acquired_values'], $row->medium_acquired);
        $this->pushAuditValue($item['campaign_acquired_values'], $row->campaign_acquired);
        $this->pushAuditValue($item['acquired_ids'], $row->acquired_id);
        $this->pushAuditValue($item['content_acquired_values'], $row->content_acquired);
        $this->pushAuditValue($item['commercial_user_ids'], $row->commercial_user_id);
        $this->pushAuditValue($item['commercial_user_names'], $row->commercial_user_name);
        $this->pushAuditValue($item['interest_origin_delegations'], $row->interest_origin_delegation);
        $this->pushAuditValue($item['interest_origin_zones'], $row->interest_origin_zone);
        $this->pushAuditValue($item['vehicle_interests'], $row->vehicle_interest);

        if ($this->isSaleAttributionRow($row)) {
            $saleAmount = $row->sold_amount !== null
                ? (float) $row->sold_amount
                : ((float) ($row->opo_for_importe_total ?? 0) > 0 ? (float) $row->opo_for_importe_total : null);

            if ($saleAmount !== null) {
                $this->pushAuditValue($item['sale_amounts'], round($saleAmount, 2));
            }
        }

        if ($this->isPurchaseAttributionRow($row)) {
            $purchaseAmount = abs((float) ($row->opo_for_importe_total ?? 0));

            if ($purchaseAmount > 0) {
                $this->pushAuditValue($item['purchase_amounts'], round($purchaseAmount, 2));
            }
        }

        $metricDate = $this->auditMetricDateForRow($row);

        if ($metricDate !== null) {
            $this->pushAuditValue($item['metric_dates'], $metricDate);
        }
    }

    private function finalizeAuditRow(array $item): array
    {
        sort($item['interest_ids']);
        sort($item['campaign_ids']);
        sort($item['campaign_names']);
        sort($item['source_campaign_names']);
        sort($item['metric_dates']);

        return array_merge($item, [
            'metric_date' => $item['metric_dates'][0] ?? ($item['interest_functional_created_ats'][0] ?? null),
            'interest_id' => $this->singleAuditValue($item['interest_ids']),
            'opportunity_id' => $this->singleAuditValue($item['opportunity_ids']),
            'campaign_id' => $this->singleAuditValue($item['campaign_ids']),
            'campaign_name' => $this->singleAuditValue($item['campaign_names']),
            'source_campaign_name' => $this->singleAuditValue($item['source_campaign_names']),
            'source_acquired' => $this->singleAuditValue($item['source_acquired_values']),
            'medium_acquired' => $this->singleAuditValue($item['medium_acquired_values']),
            'campaign_acquired' => $this->singleAuditValue($item['campaign_acquired_values']),
            'portal' => $this->singleAuditValue($item['opportunity_portals']),
            'managed_by' => $this->singleAuditValue($item['commercial_user_names']) ?? $this->singleAuditValue($item['opportunity_owner_names']),
            'sale_amount' => $item['sale_amounts'] !== [] ? round(array_sum($item['sale_amounts']), 2) : null,
            'purchase_amount' => $item['purchase_amounts'] !== [] ? round(array_sum($item['purchase_amounts']), 2) : null,
        ]);
    }

    private function pushAuditValue(array &$values, mixed $value): void
    {
        if ($value === null) {
            return;
        }

        $normalized = is_string($value) ? trim($value) : $value;

        if ($normalized === '') {
            return;
        }

        if (! in_array($normalized, $values, true)) {
            $values[] = $normalized;
        }
    }

    private function singleAuditValue(array $values): mixed
    {
        return count($values) === 1 ? $values[0] : null;
    }

    private function auditDate(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function auditMetricDateForRow(object $row): ?string
    {
        return $this->auditDate($row->cv_signed_date)
            ?? $this->auditDate($row->opportunity_created_date)
            ?? $this->auditDate($row->interest_functional_created_at);
    }

    private function closedLostSql(): string
    {
        return "LOWER(COALESCE(so.stage_name, '')) = 'cerrada perdida'";
    }

    private function reportableOpportunitySql(?string $alias = null): string
    {
        $prefix = $alias === null ? '' : $alias.'.';
        $confirmedSource = SalesforceOpportunity::DELETION_SOURCE_QUERY_ALL;

        return "({$prefix}is_deleted = 0 OR {$prefix}deletion_detection_source IS NULL OR {$prefix}deletion_detection_source <> '{$confirmedSource}')";
    }

    private function isConfirmedDeletedOpportunityRow(object $row): bool
    {
        return (bool) ($row->opportunity_is_deleted ?? false)
            && ($row->opportunity_deletion_source ?? null) === SalesforceOpportunity::DELETION_SOURCE_QUERY_ALL;
    }

    private function ventaOpportunitySql(): string
    {
        $recordType = $this->recordTypeSql();

        return "((so.salesforce_id IS NULL AND ca.has_opportunity = 1) OR (($recordType LIKE '%venta%') OR ($recordType LIKE '%cambio%' AND COALESCE(so.opo_for_importe_total, 0) > 0)))";
    }

    private function tasacionOpportunitySql(): string
    {
        $recordType = $this->recordTypeSql();

        return "(($recordType LIKE '%tasaci%') OR ($recordType LIKE '%cambio%' AND COALESCE(so.opo_for_importe_total, 0) < 0))";
    }

    private function ventaSignedSql(): string
    {
        $legacySigned = '(so.salesforce_id IS NULL AND ca.has_sale = 1)';
        $opportunitySigned = "(so.cv_signed = 1 AND NOT ({$this->closedLostSql()}) AND {$this->ventaOpportunitySql()})";

        return "({$legacySigned} OR {$opportunitySigned})";
    }

    private function tasacionSignedSql(): string
    {
        return "(so.cv_signed = 1 AND NOT ({$this->closedLostSql()}) AND {$this->tasacionOpportunitySql()})";
    }

    private function displayCampaign(array $row): string
    {
        if (($row['campaign_source_type'] ?? null) === 'salesforce_origin') {
            return implode(' · ', array_filter([
                $row['source_acquired'] ?? null,
                $row['medium_acquired'] ?? null,
            ])) ?: ($row['campaign_name'] ?? '-');
        }

        return $row['campaign_name'] ?: ($row['campaign_acquired'] ?: ($row['campaign_id'] ?: '-'));
    }

    private function mainCampaignRows(array $rows, array $filters): array
    {
        $rows = array_values(array_filter($rows, fn (array $row): bool => $this->includeCampaignForContext($row, $filters)));

        if (filled($filters['campaign_status'] ?? null)) {
            $rows = array_values(array_filter($rows, function (array $row) use ($filters): bool {
                return $filters['campaign_status'] === 'active'
                    ? $this->campaignIsActive($row)
                    : ! $this->campaignIsActive($row);
            }));
        }

        if (filled($filters['classification'] ?? null)) {
            $rows = array_values(array_filter($rows, fn (array $row): bool => ($row['classification'] ?? null) === $filters['classification']));
        }

        return $rows;
    }

    private function platformRows(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $row): bool => in_array(($row['platform'] ?? null), ['google_ads', 'meta'], true)));
    }

    /**
     * Aggregate the operational comparison from the rendered campaign rows.
     *
     * Attribution has already been grouped by canonical platform/campaign and
     * all request filters have already been applied at this point.  Keeping the
     * aggregation here therefore prevents a second dataset (or a name-based
     * campaign match) from changing the KPI universe.
     *
     * @return array<int, array<string, mixed>>
     */
    private function operationalPlatformBars(array $rows, bool $opportunityComplete, ?string $context): array
    {
        return collect($this->platformRows($rows))
            ->groupBy('platform')
            ->map(function (Collection $items, string $platform) use ($opportunityComplete, $context): array {
                $rows = $items->all();
                $platformLeadsAvailable = collect($rows)->contains(
                    static fn (array $row): bool => $row['platform_leads'] !== null
                );
                $saleAmountAvailable = collect($rows)->contains(
                    static fn (array $row): bool => $row['sale_amount'] !== null
                );
                $appraisalAmountAvailable = collect($rows)->contains(
                    static fn (array $row): bool => $row['appraisal_amount'] !== null
                );

                $totals = $this->withRatios([
                    'platform' => $platform,
                    'account_id' => null,
                    'account_name' => null,
                    'source_acquired' => null,
                    'medium_acquired' => null,
                    'campaign_acquired' => null,
                    'campaign_id' => null,
                    'campaign_name' => null,
                    'spend' => round((float) array_sum(array_column($rows, 'spend')), 2),
                    'impressions' => (int) array_sum(array_column($rows, 'impressions')),
                    'clicks' => (int) array_sum(array_column($rows, 'clicks')),
                    'platform_leads' => $platformLeadsAvailable
                        ? (int) array_sum(array_map(static fn (array $row): int => (int) ($row['platform_leads'] ?? 0), $rows))
                        : null,
                    'platform_conversions' => collect($rows)->contains(
                        static fn (array $row): bool => $row['platform_conversions'] !== null
                    )
                        ? (float) array_sum(array_map(static fn (array $row): float => (float) ($row['platform_conversions'] ?? 0), $rows))
                        : null,
                    'leads_salesforce' => (int) array_sum(array_column($rows, 'leads_salesforce')),
                    'opportunities' => (int) array_sum(array_column($rows, 'opportunities')),
                    'reservations' => (int) array_sum(array_column($rows, 'reservations')),
                    'live_reservations' => (int) array_sum(array_column($rows, 'live_reservations')),
                    'fallen_reservations' => (int) array_sum(array_column($rows, 'fallen_reservations')),
                    'sales' => (int) array_sum(array_column($rows, 'sales')),
                    'sale_amount' => $saleAmountAvailable
                        ? (float) array_sum(array_map(static fn (array $row): float => (float) ($row['sale_amount'] ?? 0), $rows))
                        : null,
                    'appraisals_generated' => (int) array_sum(array_column($rows, 'appraisals_generated')),
                    'purchases' => (int) array_sum(array_column($rows, 'purchases')),
                    'appraisal_amount' => $appraisalAmountAvailable
                        ? (float) array_sum(array_map(static fn (array $row): float => (float) ($row['appraisal_amount'] ?? 0), $rows))
                        : null,
                ]);
                $totals['result_count'] = $opportunityComplete
                    ? $this->resultCountForTotals($totals, $context)
                    : null;
                $totals['cost_per_result'] = $opportunityComplete
                    ? $this->divide($totals['spend'], $totals['result_count'])
                    : null;

                if (! $opportunityComplete) {
                    $totals = $this->withoutOpportunityMetrics($totals);
                }

                return $totals;
            })
            ->sortByDesc('spend')
            ->values()
            ->all();
    }

    public function campaignEntityRows(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $row): bool => in_array(($row['platform'] ?? null), ['google_ads', 'meta'], true)
            && ! in_array(($row['campaign_source_type'] ?? null), ['salesforce_campaign_without_spend', 'salesforce_origin'], true)));
    }

    private function summaryFromRows(array $rows, array $allRows, array $filters, array $period, array $attributionAnalytics, array $economicEvidence, array $availability, bool $includeDiagnostics = true, bool $includeFilters = true): array
    {
        $attributionTotals = $attributionAnalytics['totals'];
        $totals = $this->withRatios([
            'platform' => null,
            'account_id' => null,
            'account_name' => null,
            'source_acquired' => null,
            'medium_acquired' => null,
            'campaign_acquired' => null,
            'campaign_id' => null,
            'campaign_name' => null,
            'spend' => array_sum(array_column($rows, 'spend')),
            'impressions' => array_sum(array_column($rows, 'impressions')),
            'clicks' => array_sum(array_column($rows, 'clicks')),
            'platform_leads' => collect($rows)->contains(fn (array $row) => $row['platform_leads'] !== null)
                ? array_sum(array_map(fn (array $row) => (int) ($row['platform_leads'] ?? 0), $rows))
                : null,
            'platform_conversions' => array_sum(array_column($rows, 'platform_conversions')),
            'leads_salesforce' => $attributionTotals['leads_salesforce'],
            'opportunities' => $attributionTotals['opportunities'],
            'reservations' => $attributionTotals['reservations'],
            'live_reservations' => $attributionTotals['live_reservations'],
            'fallen_reservations' => $attributionTotals['fallen_reservations'],
            'sales' => $attributionTotals['sales'],
            'sale_amount' => $attributionTotals['sale_amount'],
            'appraisals_generated' => $attributionTotals['appraisals_generated'],
            'purchases' => $attributionTotals['purchases'],
            'appraisal_amount' => $attributionTotals['appraisal_amount'],
        ]);
        $totals = $this->applyBusinessScopeCapabilities($totals, $filters['business_scope']);
        $totals['result_count'] = CampaignBusinessScope::hasCommercialMetrics($filters['business_scope'])
            ? $this->resultCountForTotals($totals, $filters['context'] ?? 'all')
            : null;
        $totals['cost_per_result'] = CampaignBusinessScope::hasCommercialMetrics($filters['business_scope'])
            ? $this->divide((float) $totals['spend'], (int) $totals['result_count'])
            : null;
        $totals['interests_salesforce'] = (int) $totals['leads_salesforce'];
        $totals['lead_attribution_appearances'] = array_sum(array_map(
            static fn (array $row): int => (int) ($row['leads_salesforce'] ?? 0),
            $rows
        ));
        $totals['lead_attribution_overlap'] = max(
            $totals['lead_attribution_appearances'] - (int) $totals['leads_salesforce'],
            0
        );
        $charts = $this->charts($rows, $filters, $period, $totals, $attributionAnalytics);
        $coverageWarnings = collect($availability['platforms'] ?? [])
            ->filter(static fn (array $state): bool => ($state['status'] ?? null) === 'blocked')
            ->map(static fn (array $state, string $platform): string => sprintf(
                'Las métricas de %s están bloqueadas: %s',
                $platform,
                $state['reason'] ?? 'No existe cobertura verificable para la cuenta solicitada.',
            ))
            ->values()
            ->all();
        $warnings = array_values(array_unique(array_merge($this->warnings($rows, $totals, $period, $filters), $coverageWarnings)));
        $publicWarnings = array_values(array_unique(array_merge($this->publicWarnings($totals), $coverageWarnings)));
        $datasetMetadata = $this->campaignDatasetMetadata($period, $filters);

        return [
            'ok' => count($rows) > 0,
            'business_scope' => $filters['business_scope'],
            'business_scope_label' => CampaignBusinessScope::label($filters['business_scope']),
            'selected_context' => $filters['context'],
            'selected_context_label' => $this->contextLabel($filters['context']),
            'period_mode' => 'interest_pivot',
            'periodo_actual' => [
                'inicio' => $period['start'],
                'fin' => $period['end'],
            ],
            'datos_actualizados' => $datasetMetadata['dataset_cutoff_at'],
            'salesforce_interests_synced_at' => $datasetMetadata['salesforce_interests_synced_at'],
            'salesforce_leads_synced_at' => $datasetMetadata['salesforce_leads_synced_at'],
            'meta_synced_at' => $datasetMetadata['meta_synced_at'],
            'google_synced_at' => $datasetMetadata['google_synced_at'],
            'attribution_built_at' => $datasetMetadata['attribution_built_at'],
            'dataset_generated_at' => $datasetMetadata['dataset_generated_at'],
            'dataset_cutoff_at' => $datasetMetadata['dataset_cutoff_at'],
            'dataset_freshness_reason' => $datasetMetadata['dataset_freshness_reason'],
            'dataset_timezone' => self::REPORT_TIMEZONE,
            'availability' => $availability,
            'kpis' => $totals,
            'warnings' => $warnings,
            'public_warnings' => $publicWarnings,
            'charts' => $charts,
            'daily_investment_leads' => $charts['daily_evolution'],
            'daily_results' => $charts['daily_reservations_sales'],
            'platform_comparison' => $charts['platforms'],
            'review_campaigns' => $this->reviewCampaigns($rows, $filters),
            'source_reconciliation' => $this->sourceReconciliation($filters, $period),
            'diagnostics' => $includeDiagnostics ? $this->diagnostics($allRows, $period, $filters) : [],
            'filters' => $includeFilters ? $this->filterOptionsCached(
                $filters['business_scope'],
                (bool) ($filters['business_scope_explicit'] ?? false),
            ) : [],
        ];
    }

    private function rankingsFromRows(array $rows, array $filters): array
    {
        $paidSaleRows = $this->rowsWithPositiveResultAndSpend($rows, 'sales', 'cost_per_sale');
        $paidPurchaseRows = $this->rowsWithPositiveResultAndSpend($rows, 'purchases', 'cost_per_purchase');

        if (! CampaignBusinessScope::hasCommercialMetrics($filters['business_scope'])) {
            return [
                'top_spend' => $this->top(array_values(array_filter($rows, fn (array $row): bool => (float) ($row['spend'] ?? 0) > 0)), 'spend'),
                'top_impressions' => $this->top($rows, 'impressions'),
                'top_leads_salesforce' => $this->top($rows, 'leads_salesforce'),
                'best_ctr' => $this->top($rows, 'ctr', requireValue: true),
                'best_cpc' => $this->top($rows, 'cpc', ascending: true, requireValue: true),
                'best_cost_per_lead' => $this->top($rows, 'cost_per_lead', ascending: true, requireValue: true),
                'review_campaigns' => $this->reviewCampaigns($rows, $filters),
                'review_tracking' => $this->classification($rows, 'Revisar tracking'),
                'boost' => $this->classification($rows, 'Potenciar'),
                'review' => $this->classification($rows, 'Revisar'),
                'stop' => $this->classification($rows, 'Parar'),
            ];
        }

        return [
            'top_spend' => $this->top(array_values(array_filter($rows, fn (array $row): bool => (float) ($row['spend'] ?? 0) > 0)), 'spend'),
            'top_impressions' => $this->top($rows, 'impressions'),
            'top_leads_salesforce' => $this->top($rows, 'leads_salesforce'),
            'top_opportunities' => $this->top($rows, 'opportunities'),
            'top_reservations' => $this->top($rows, 'reservations'),
            'top_sales' => $this->top($rows, 'sales'),
            'top_purchases' => $this->top($rows, 'purchases'),
            'top_sale_amount' => $this->top($rows, 'sale_amount', requireValue: true),
            'best_roas' => $this->top($rows, 'roas', requireValue: true),
            'best_ctr' => $this->top($rows, 'ctr', requireValue: true),
            'best_cpc' => $this->top($rows, 'cpc', ascending: true, requireValue: true),
            'best_cost_per_sale' => $this->top($paidSaleRows, 'cost_per_sale', ascending: true, requireValue: true),
            'best_cost_per_purchase' => $this->top($paidPurchaseRows, 'cost_per_purchase', ascending: true, requireValue: true),
            'best_cost_per_lead' => $this->top($rows, 'cost_per_lead', ascending: true, requireValue: true),
            'best_cost_per_opportunity' => $this->top($rows, 'cost_per_opportunity', ascending: true, requireValue: true),
            'best_cost_per_result' => $this->top($rows, 'cost_per_result', ascending: true, requireValue: true),
            'best_lead_to_purchase' => $this->top($rows, 'lead_to_purchase', requireValue: true),
            'worst_cost_per_sale' => $this->top($paidSaleRows, 'cost_per_sale', requireValue: true),
            'high_spend_low_conversion' => collect($rows)->sortByDesc('spend')->sortBy('sales')->take(5)->values()->all(),
            'many_leads_few_sales' => collect($rows)->sortByDesc('leads_salesforce')->sortBy('sales')->take(5)->values()->all(),
            'many_leads_few_purchases' => collect($rows)->sortByDesc('leads_salesforce')->sortBy('purchases')->take(5)->values()->all(),
            'review_campaigns' => $this->reviewCampaigns($rows, $filters),
            'review_tracking' => $this->classification($rows, 'Revisar tracking'),
            'boost' => $this->classification($rows, 'Potenciar'),
            'review' => $this->classification($rows, 'Revisar'),
            'stop' => $this->classification($rows, 'Parar'),
        ];
    }

    private function rowsWithPositiveResultAndSpend(array $rows, string $resultKey, string $metricKey): array
    {
        return array_values(array_filter($rows, function (array $row) use ($resultKey, $metricKey): bool {
            return (float) ($row['spend'] ?? 0) > 0
                && (int) ($row[$resultKey] ?? 0) > 0
                && ($row[$metricKey] ?? null) !== null
                && (float) ($row[$metricKey] ?? 0) > 0;
        }));
    }

    private function charts(array $rows, array $filters, array $period, array $totals, array $attributionAnalytics): array
    {
        return [
            'monthly_evolution' => $attributionAnalytics['monthly_evolution'],
            'daily_evolution' => $attributionAnalytics['daily_evolution'],
            'daily_reservations_sales' => $attributionAnalytics['daily_reservations_sales'],
            'funnel' => $this->funnelChart($totals, $filters['context'] ?? 'venta', $filters['business_scope']),
            'platforms' => $this->platformBars($rows, $filters['business_scope']),
        ];
    }

    private function attributionAnalytics(array $rows, array $filters, array $period): array
    {
        $includeAccount = (bool) ($filters['business_scope_explicit'] ?? false);
        $visibleRowKeys = array_fill_keys(array_map(fn (array $row): string => $this->rowKey($row, $includeAccount), $rows), true);
        $monthlyEvolution = $this->emptyMonthlyEvolution($period);
        $dailyLeadCounts = [];
        $dailyLeadKeys = [];
        $dailyReservationCounts = [];
        $dailyReservationKeys = [];
        $dailySalesCounts = [];
        $dailySalesKeys = [];
        $dailyPurchaseCounts = [];
        $dailyPurchaseKeys = [];
        $monthlyLeadKeys = [];
        $monthlyOpportunityKeys = [];
        $monthlyReservationKeys = [];
        $monthlySaleKeys = [];
        $monthlyAppraisalKeys = [];
        $monthlyPurchaseKeys = [];
        $leadIds = [];
        $opportunities = [];

        if ($visibleRowKeys !== []) {
            $monthlyStart = CarbonImmutable::parse($period['end_local'])->subMonthsNoOverflow(23)->startOfMonth()->startOfDay();

            $query = DB::table('campaign_lead_attributions as cla')
                ->leftJoinSub($this->canonicalCampaignAttributionSubquery(), 'ca', function ($join): void {
                    $join->on('ca.interest_id', '=', 'cla.interest_id')
                        ->on('ca.platform', '=', 'cla.platform');
                })
                ->leftJoin('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
                ->where('cla.interest_functional_created_at', '>=', $monthlyStart->utc())
                ->where('cla.interest_functional_created_at', '<', $period['end_at']);

            $this->applyLeadAttributionFilters($query, $filters, 'cla');

            if (filled($filters['campaign_source_type'] ?? null)) {
                if ($filters['campaign_source_type'] === 'platform_campaign') {
                    $query->where('cla.platform', '<>', 'salesforce');
                } else {
                    $query->where('cla.platform', 'salesforce');
                }
            }

            $this->applyCampaignContextFilter($query, $filters, 'cla');

            $query
                ->select([
                    'cla.id',
                    'cla.interest_functional_created_at',
                    'cla.platform',
                    DB::raw((($filters['business_scope_explicit'] ?? false)
                        ? 'COALESCE(cla.account_id, ca.account_id)'
                        : 'NULL').' as account_id'),
                    'cla.campaign_id',
                    'cla.campaign_name',
                    'cla.source_campaign_name',
                    'cla.campaign_acquired',
                    'cla.campaign_type',
                    'cla.interest_id',
                    'cla.opportunity_id',
                    'cla.has_opportunity',
                    'cla.has_reservation',
                    'cla.has_sale',
                    'cla.has_purchase',
                    'cla.sold_amount',
                    'so.opo_for_importe_total',
                    'so.is_deleted as opportunity_is_deleted',
                    'so.deletion_detection_source as opportunity_deletion_source',
                ])
                ->orderBy('cla.id')
                ->chunkById(1000, function ($chunk) use (
                    $period,
                    $visibleRowKeys,
                    $includeAccount,
                    &$monthlyEvolution,
                    &$dailyLeadCounts,
                    &$dailyLeadKeys,
                    &$dailyReservationCounts,
                    &$dailyReservationKeys,
                    &$dailySalesCounts,
                    &$dailySalesKeys,
                    &$dailyPurchaseCounts,
                    &$dailyPurchaseKeys,
                    &$monthlyLeadKeys,
                    &$monthlyOpportunityKeys,
                    &$monthlyReservationKeys,
                    &$monthlySaleKeys,
                    &$monthlyAppraisalKeys,
                    &$monthlyPurchaseKeys,
                    &$leadIds,
                    &$opportunities,
                ): void {
                    foreach ($chunk as $row) {
                        $identity = $this->rowKey($this->attributionIdentityRow($row), $includeAccount);

                        if (! isset($visibleRowKeys[$identity])) {
                            continue;
                        }

                        $leadCreatedAt = $this->reportDateTime($row->interest_functional_created_at);

                        if ($leadCreatedAt === null) {
                            continue;
                        }

                        $monthKey = $leadCreatedAt->format('Y-m');

                        if (isset($monthlyEvolution[$monthKey])) {
                            $this->accumulateMonthlyAttributionRow(
                                $monthlyEvolution[$monthKey],
                                $row,
                                $monthKey,
                                $monthlyLeadKeys,
                                $monthlyOpportunityKeys,
                                $monthlyReservationKeys,
                                $monthlySaleKeys,
                                $monthlyAppraisalKeys,
                                $monthlyPurchaseKeys,
                            );
                        }

                        $metricDate = $leadCreatedAt->toDateString();

                        if ($metricDate < $period['start'] || $metricDate > $period['end']) {
                            continue;
                        }

                        $this->accumulateDailyAndTotalAttributionRow(
                            $row,
                            $metricDate,
                            $leadIds,
                            $opportunities,
                            $dailyLeadCounts,
                            $dailyLeadKeys,
                            $dailyReservationCounts,
                            $dailyReservationKeys,
                            $dailySalesCounts,
                            $dailySalesKeys,
                            $dailyPurchaseCounts,
                            $dailyPurchaseKeys,
                        );
                    }
                }, 'cla.id', 'id');
        }

        return [
            'totals' => $this->finalizeAttributionTotals($leadIds, $opportunities),
            'daily_evolution' => $this->buildDailyLeadEvolution($filters, $period, $dailyLeadCounts),
            'daily_reservations_sales' => $this->buildDailyReservationSales($period, $dailyReservationCounts, $dailySalesCounts, $dailyPurchaseCounts),
            'monthly_evolution' => $this->buildMonthlyEvolution($monthlyEvolution, $filters, $period),
        ];
    }

    private function emptyMonthlyEvolution(array $period): array
    {
        $start = CarbonImmutable::parse($period['end_local'])->subMonthsNoOverflow(23)->startOfMonth()->startOfDay();
        $end = CarbonImmutable::parse($period['end_local'])->endOfDay();
        $months = [];
        $cursor = $start->startOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $key = $cursor->format('Y-m');
            $months[$key] = [
                'date' => $cursor->toDateString(),
                'label' => ucfirst($cursor->locale('es')->translatedFormat('F')),
                'spend' => 0.0,
                'impressions' => 0,
                'clicks' => 0,
                'leads_salesforce' => 0,
                'opportunities' => 0,
                'reservations' => 0,
                'sales' => 0,
                'appraisals_generated' => 0,
                'purchases' => 0,
            ];
            $cursor = $cursor->addMonthNoOverflow();
        }

        return $months;
    }

    private function accumulateMonthlyAttributionRow(
        array &$month,
        object $row,
        string $monthKey,
        array &$leadKeys,
        array &$opportunityKeys,
        array &$reservationKeys,
        array &$saleKeys,
        array &$appraisalKeys,
        array &$purchaseKeys,
    ): void {
        if (filled($row->interest_id)) {
            $leadKey = $monthKey.'|'.$row->interest_id;

            if (! isset($leadKeys[$leadKey])) {
                $month['leads_salesforce']++;
                $leadKeys[$leadKey] = true;
            }
        }

        if ($this->isConfirmedDeletedOpportunityRow($row)) {
            return;
        }

        if (! filled($row->opportunity_id)) {
            return;
        }

        $opportunityId = (string) $row->opportunity_id;

        if ((bool) $row->has_opportunity) {
            $opportunityKey = $monthKey.'|'.$opportunityId;

            if (! isset($opportunityKeys[$opportunityKey])) {
                $month['opportunities']++;
                $opportunityKeys[$opportunityKey] = true;
            }
        }

        if ($row->platform === 'salesforce') {
            return;
        }

        if ((bool) $row->has_reservation) {
            $reservationKey = $monthKey.'|'.$opportunityId;

            if (! isset($reservationKeys[$reservationKey])) {
                $month['reservations']++;
                $reservationKeys[$reservationKey] = true;
            }
        }

        if ($this->isSaleAttributionRow($row)) {
            $saleKey = $monthKey.'|'.$opportunityId;

            if (! isset($saleKeys[$saleKey])) {
                $month['sales']++;
                $saleKeys[$saleKey] = true;
            }
        }

        if ((bool) $row->has_opportunity && $row->campaign_type === 'tasacion') {
            $appraisalKey = $monthKey.'|'.$opportunityId;

            if (! isset($appraisalKeys[$appraisalKey])) {
                $month['appraisals_generated']++;
                $appraisalKeys[$appraisalKey] = true;
            }
        }

        if ($this->isPurchaseAttributionRow($row)) {
            $purchaseKey = $monthKey.'|'.$opportunityId;

            if (! isset($purchaseKeys[$purchaseKey])) {
                $month['purchases']++;
                $purchaseKeys[$purchaseKey] = true;
            }
        }
    }

    private function accumulateDailyAndTotalAttributionRow(
        object $row,
        string $metricDate,
        array &$leadIds,
        array &$opportunities,
        array &$dailyLeadCounts,
        array &$dailyLeadKeys,
        array &$dailyReservationCounts,
        array &$dailyReservationKeys,
        array &$dailySalesCounts,
        array &$dailySalesKeys,
        array &$dailyPurchaseCounts,
        array &$dailyPurchaseKeys,
    ): void {
        if (filled($row->interest_id)) {
            $leadId = (string) $row->interest_id;
            $leadIds[$leadId] = true;
            $dailyLeadKey = $metricDate.'|'.$leadId;

            if (! isset($dailyLeadKeys[$dailyLeadKey])) {
                $dailyLeadCounts[$metricDate] = ($dailyLeadCounts[$metricDate] ?? 0) + 1;
                $dailyLeadKeys[$dailyLeadKey] = true;
            }
        }

        if ($this->isConfirmedDeletedOpportunityRow($row)) {
            return;
        }

        if (! filled($row->opportunity_id)) {
            return;
        }

        $opportunityId = (string) $row->opportunity_id;
        $isSale = $this->isSaleAttributionRow($row);
        $isTasacion = ($row->campaign_type ?? null) === 'tasacion';
        $saleAmount = null;

        if ($isSale) {
            $fallbackAmount = (float) ($row->opo_for_importe_total ?? 0);
            $saleAmount = $row->sold_amount !== null
                ? (float) $row->sold_amount
                : ($fallbackAmount > 0 ? $fallbackAmount : null);
        }

        $purchaseAmount = $this->isPurchaseAttributionRow($row)
            ? abs((float) ($row->opo_for_importe_total ?? 0))
            : null;

        $opportunities[$opportunityId] ??= [
            'has_opportunity' => false,
            'has_reservation' => false,
            'has_live_reservation' => false,
            'has_fallen_reservation' => false,
            'has_sale' => false,
            'has_appraisal_generated' => false,
            'has_purchase' => false,
            'sale_amount' => null,
            'appraisal_amount' => null,
        ];

        $opportunities[$opportunityId]['has_opportunity'] = $opportunities[$opportunityId]['has_opportunity'] || (bool) $row->has_opportunity;

        if ($row->platform === 'salesforce') {
            return;
        }
        $opportunities[$opportunityId]['has_reservation'] = $opportunities[$opportunityId]['has_reservation'] || (bool) $row->has_reservation;
        $opportunities[$opportunityId]['has_live_reservation'] = $opportunities[$opportunityId]['has_live_reservation']
            || ((bool) $row->has_reservation && ($isTasacion || ! $isSale));
        $opportunities[$opportunityId]['has_fallen_reservation'] = $opportunities[$opportunityId]['has_fallen_reservation']
            || ((bool) $row->has_reservation && ! $isTasacion && $isSale);
        $opportunities[$opportunityId]['has_sale'] = $opportunities[$opportunityId]['has_sale'] || $isSale;
        $opportunities[$opportunityId]['has_appraisal_generated'] = $opportunities[$opportunityId]['has_appraisal_generated']
            || ((bool) $row->has_opportunity && $isTasacion);
        $opportunities[$opportunityId]['has_purchase'] = $opportunities[$opportunityId]['has_purchase'] || $this->isPurchaseAttributionRow($row);

        if ($saleAmount !== null && $opportunities[$opportunityId]['sale_amount'] === null) {
            $opportunities[$opportunityId]['sale_amount'] = $saleAmount;
        }

        if ($purchaseAmount !== null && $opportunities[$opportunityId]['appraisal_amount'] === null) {
            $opportunities[$opportunityId]['appraisal_amount'] = $purchaseAmount;
        }

        if ((bool) $row->has_reservation) {
            $reservationKey = $metricDate.'|'.$opportunityId;

            if (! isset($dailyReservationKeys[$reservationKey])) {
                $dailyReservationCounts[$metricDate] = ($dailyReservationCounts[$metricDate] ?? 0) + 1;
                $dailyReservationKeys[$reservationKey] = true;
            }
        }

        if ($isSale) {
            $saleKey = $metricDate.'|'.$opportunityId;

            if (! isset($dailySalesKeys[$saleKey])) {
                $dailySalesCounts[$metricDate] = ($dailySalesCounts[$metricDate] ?? 0) + 1;
                $dailySalesKeys[$saleKey] = true;
            }
        }

        if ($this->isPurchaseAttributionRow($row)) {
            $purchaseKey = $metricDate.'|'.$opportunityId;

            if (! isset($dailyPurchaseKeys[$purchaseKey])) {
                $dailyPurchaseCounts[$metricDate] = ($dailyPurchaseCounts[$metricDate] ?? 0) + 1;
                $dailyPurchaseKeys[$purchaseKey] = true;
            }
        }
    }

    private function finalizeAttributionTotals(array $leadIds, array $opportunities): array
    {
        $saleAmounts = array_values(array_filter(array_map(
            static fn (array $row): ?float => $row['has_sale'] && $row['sale_amount'] !== null ? (float) $row['sale_amount'] : null,
            $opportunities
        ), static fn (?float $value): bool => $value !== null));
        $appraisalAmounts = array_values(array_filter(array_map(
            static fn (array $row): ?float => $row['has_purchase'] && $row['appraisal_amount'] !== null ? (float) $row['appraisal_amount'] : null,
            $opportunities
        ), static fn (?float $value): bool => $value !== null));

        return [
            'leads_salesforce' => count($leadIds),
            'opportunities' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_opportunity'])),
            'reservations' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_reservation'])),
            'live_reservations' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_live_reservation'])),
            'fallen_reservations' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_fallen_reservation'])),
            'sales' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_sale'])),
            'sale_amount' => $saleAmounts !== [] ? round(array_sum($saleAmounts), 2) : null,
            'appraisals_generated' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_appraisal_generated'])),
            'purchases' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_purchase'])),
            'appraisal_amount' => $appraisalAmounts !== [] ? round(array_sum($appraisalAmounts), 2) : null,
        ];
    }

    private function buildDailyLeadEvolution(array $filters, array $period, array $dailyLeadCounts): array
    {
        if (filled($filters['campaign_source_type'] ?? null) && $filters['campaign_source_type'] !== 'platform_campaign') {
            $spendByDate = [];
        } else {
            $metricQuery = DB::table('campaign_platform_daily_metrics')
                ->where('metric_date', '>=', $period['start'])
                ->where('metric_date', '<=', $period['end']);
            $this->applyMetricFilters($metricQuery, array_merge($filters, ['campaign_source_type' => 'platform_campaign']));

            $spendByDate = $metricQuery
                ->select('metric_date', DB::raw('SUM(COALESCE(spend, 0)) as spend'))
                ->groupBy('metric_date')
                ->pluck('spend', 'metric_date');
        }

        $rows = [];
        $cursor = CarbonImmutable::parse($period['start'])->startOfDay();
        $end = CarbonImmutable::parse($period['end'])->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $date = $cursor->toDateString();
            $rows[] = [
                'date' => $date,
                'spend' => round((float) ($spendByDate[$date] ?? 0), 2),
                'leads_salesforce' => (int) ($dailyLeadCounts[$date] ?? 0),
            ];
            $cursor = $cursor->addDay();
        }

        return $rows;
    }

    private function buildMonthlyEvolution(array $monthlyEvolution, array $filters, array $period): array
    {
        if (filled($filters['campaign_source_type'] ?? null) && $filters['campaign_source_type'] !== 'platform_campaign') {
            return array_values($monthlyEvolution);
        }

        $start = CarbonImmutable::parse($period['end_local'])->subMonthsNoOverflow(23)->startOfMonth()->startOfDay();
        $end = CarbonImmutable::parse($period['end_local'])->endOfDay();

        $metricQuery = DB::table('campaign_platform_daily_metrics')
            ->where('metric_date', '>=', $start->toDateString())
            ->where('metric_date', '<=', $end->toDateString());
        $this->applyMetricFilters($metricQuery, array_merge($filters, ['campaign_source_type' => 'platform_campaign']));

        $metricQuery
            ->select([
                DB::raw('SUBSTR(metric_date, 1, 7) as metric_month'),
                'platform',
                'campaign_id',
                'campaign_name',
                DB::raw('SUM(COALESCE(spend, 0)) as spend'),
                DB::raw('SUM(COALESCE(impressions, 0)) as impressions'),
                DB::raw('SUM(COALESCE(clicks, 0)) as clicks'),
            ])
            ->groupBy(DB::raw('SUBSTR(metric_date, 1, 7)'), 'platform', 'campaign_id', 'campaign_name')
            ->get()
            ->each(function (object $row) use (&$monthlyEvolution, $filters): void {
                $campaign = (array) $row;

                if (! $this->includeCampaignForContext($campaign, $filters)) {
                    return;
                }

                $month = (string) $row->metric_month;

                if (! isset($monthlyEvolution[$month])) {
                    return;
                }

                $monthlyEvolution[$month]['spend'] = round($monthlyEvolution[$month]['spend'] + (float) $row->spend, 2);
                $monthlyEvolution[$month]['impressions'] += (int) $row->impressions;
                $monthlyEvolution[$month]['clicks'] += (int) $row->clicks;
            });

        return array_values($monthlyEvolution);
    }

    private function buildDailyReservationSales(array $period, array $dailyReservationCounts, array $dailySalesCounts, array $dailyPurchaseCounts): array
    {
        $rows = [];
        $cursor = CarbonImmutable::parse($period['start'])->startOfDay();
        $end = CarbonImmutable::parse($period['end'])->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $date = $cursor->toDateString();
            $rows[] = [
                'date' => $date,
                'reservations' => (int) ($dailyReservationCounts[$date] ?? 0),
                'sales' => (int) ($dailySalesCounts[$date] ?? 0),
                'purchases' => (int) ($dailyPurchaseCounts[$date] ?? 0),
            ];
            $cursor = $cursor->addDay();
        }

        return $rows;
    }

    private function monthlyEvolution(array $filters, array $period): array
    {
        $start = CarbonImmutable::parse($period['end_local'])->subMonthsNoOverflow(23)->startOfMonth()->startOfDay();
        $end = CarbonImmutable::parse($period['end_local'])->endOfDay();
        $startUtc = $start->utc();
        $endUtcExclusive = $end->addDay()->startOfDay()->utc();
        $months = [];
        $cursor = $start->startOfMonth();
        $leadKeysByMonth = [];
        $opportunityKeysByMonth = [];
        $reservationKeysByMonth = [];
        $saleKeysByMonth = [];
        $appraisalKeysByMonth = [];
        $purchaseKeysByMonth = [];

        while ($cursor->lessThanOrEqualTo($end)) {
            $key = $cursor->format('Y-m');
            $months[$key] = [
                'date' => $cursor->toDateString(),
                'label' => ucfirst($cursor->locale('es')->translatedFormat('F')),
                'spend' => 0.0,
                'impressions' => 0,
                'clicks' => 0,
                'leads_salesforce' => 0,
                'opportunities' => 0,
                'reservations' => 0,
                'sales' => 0,
                'appraisals_generated' => 0,
                'purchases' => 0,
            ];
            $cursor = $cursor->addMonthNoOverflow();
        }

        $metricQuery = DB::table('campaign_platform_daily_metrics')
            ->where('metric_date', '>=', $start->toDateString())
            ->where('metric_date', '<=', $end->toDateString());
        $this->applyMetricFilters($metricQuery, array_merge($filters, ['campaign_source_type' => 'platform_campaign']));

        $metricQuery
            ->select([
                DB::raw('SUBSTR(metric_date, 1, 7) as metric_month'),
                'platform',
                'campaign_id',
                'campaign_name',
                DB::raw('SUM(COALESCE(spend, 0)) as spend'),
                DB::raw('SUM(COALESCE(impressions, 0)) as impressions'),
                DB::raw('SUM(COALESCE(clicks, 0)) as clicks'),
            ])
            ->groupBy(DB::raw('SUBSTR(metric_date, 1, 7)'), 'platform', 'campaign_id', 'campaign_name')
            ->get()
            ->each(function (object $row) use (&$months, $filters): void {
                $campaign = (array) $row;

                if (! $this->includeCampaignForContext($campaign, $filters)) {
                    return;
                }

                $month = (string) $row->metric_month;

                if (! isset($months[$month])) {
                    return;
                }

                $months[$month]['spend'] = round($months[$month]['spend'] + (float) $row->spend, 2);
                $months[$month]['impressions'] += (int) $row->impressions;
                $months[$month]['clicks'] += (int) $row->clicks;
            });

        $attributionQuery = DB::table('campaign_lead_attributions as cla')
            ->leftJoin('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
            ->where('cla.interest_functional_created_at', '>=', $startUtc)
            ->where('cla.interest_functional_created_at', '<', $endUtcExclusive);

        $this->applyLeadAttributionFilters($attributionQuery, $filters, 'cla');

        if (filled($filters['campaign_source_type'] ?? null)) {
            if ($filters['campaign_source_type'] === 'platform_campaign') {
                $attributionQuery->where('cla.platform', '<>', 'salesforce');
            } else {
                $attributionQuery->where('cla.platform', 'salesforce');
            }
        }

        $this->applyCampaignContextFilter($attributionQuery, $filters, 'cla');

        $attributionQuery
            ->select([
                'cla.interest_id',
                'cla.interest_functional_created_at',
                'cla.platform',
                'cla.campaign_id',
                'cla.campaign_name',
                'cla.opportunity_id',
                'cla.has_opportunity',
                'cla.has_reservation',
                'cla.has_sale',
                'cla.has_purchase',
                'cla.campaign_type',
                'so.is_deleted as opportunity_is_deleted',
                'so.deletion_detection_source as opportunity_deletion_source',
            ])
            ->get()
            ->each(function (object $row) use (&$months, $filters, &$opportunityKeysByMonth, &$reservationKeysByMonth, &$saleKeysByMonth, &$appraisalKeysByMonth, &$purchaseKeysByMonth): void {
                $campaign = [
                    'platform' => $row->platform,
                    'campaign_id' => $row->campaign_id,
                    'campaign_name' => $row->campaign_name,
                ];

                if (! $this->includeCampaignForContext($campaign, $filters)) {
                    return;
                }

                $month = $this->reportDateTime($row->interest_functional_created_at)?->format('Y-m');

                if ($month === null || ! isset($months[$month])) {
                    return;
                }

                $leadKey = $month.'|'.$row->interest_id;

                if (! isset($leadKeysByMonth[$leadKey])) {
                    $months[$month]['leads_salesforce']++;
                    $leadKeysByMonth[$leadKey] = true;
                }

                if ($this->isConfirmedDeletedOpportunityRow($row)) {
                    return;
                }

                if ((bool) $row->has_opportunity && filled($row->opportunity_id)) {
                    $opportunityKey = $month.'|'.$row->opportunity_id;

                    if (! isset($opportunityKeysByMonth[$opportunityKey])) {
                        $months[$month]['opportunities']++;
                        $opportunityKeysByMonth[$opportunityKey] = true;
                    }
                }

                if (filled($row->opportunity_id)) {
                    $opportunityId = (string) $row->opportunity_id;

                    if ((bool) $row->has_reservation) {
                        $reservationKey = $month.'|'.$opportunityId;

                        if (! isset($reservationKeysByMonth[$reservationKey])) {
                            $months[$month]['reservations']++;
                            $reservationKeysByMonth[$reservationKey] = true;
                        }
                    }

                    if ($this->isSaleAttributionRow($row)) {
                        $saleKey = $month.'|'.$opportunityId;

                        if (! isset($saleKeysByMonth[$saleKey])) {
                            $months[$month]['sales']++;
                            $saleKeysByMonth[$saleKey] = true;
                        }
                    }

                    if ((bool) $row->has_opportunity && $row->campaign_type === 'tasacion') {
                        $appraisalKey = $month.'|'.$opportunityId;

                        if (! isset($appraisalKeysByMonth[$appraisalKey])) {
                            $months[$month]['appraisals_generated']++;
                            $appraisalKeysByMonth[$appraisalKey] = true;
                        }
                    }

                    if ($this->isPurchaseAttributionRow($row)) {
                        $purchaseKey = $month.'|'.$opportunityId;

                        if (! isset($purchaseKeysByMonth[$purchaseKey])) {
                            $months[$month]['purchases']++;
                            $purchaseKeysByMonth[$purchaseKey] = true;
                        }
                    }
                }
            });

        return array_values($months);
    }

    private function dailyEvolution(array $filters, array $period): array
    {
        if (filled($filters['campaign_source_type'] ?? null) && $filters['campaign_source_type'] !== 'platform_campaign') {
            return [];
        }

        $metricQuery = DB::table('campaign_platform_daily_metrics')
            ->where('metric_date', '>=', $period['start'])
            ->where('metric_date', '<=', $period['end']);
        $this->applyMetricFilters($metricQuery, array_merge($filters, ['campaign_source_type' => 'platform_campaign']));

        $spendByDate = $metricQuery
            ->select('metric_date', DB::raw('SUM(COALESCE(spend, 0)) as spend'))
            ->groupBy('metric_date')
            ->pluck('spend', 'metric_date');

        $attributionQuery = DB::table('campaign_lead_attributions as cla')
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at']);

        $this->applyLeadAttributionFilters($attributionQuery, $filters, 'cla');

        if (filled($filters['campaign_source_type'] ?? null)) {
            if ($filters['campaign_source_type'] === 'platform_campaign') {
                $attributionQuery->where('cla.platform', '<>', 'salesforce');
            } else {
                $attributionQuery->where('cla.platform', 'salesforce');
            }
        }

        $this->applyCampaignContextFilter($attributionQuery, $filters, 'cla');

        $attributionByDate = $attributionQuery
            ->select([
                'cla.interest_id',
                'cla.interest_functional_created_at',
            ])
            ->get()
            ->reduce(function (array $carry, object $row): array {
                $metricDate = $this->reportDateTime($row->interest_functional_created_at)?->toDateString();

                if ($metricDate === null) {
                    return $carry;
                }

                $carry[$metricDate] ??= [];
                $carry[$metricDate][(string) $row->interest_id] = true;

                return $carry;
            }, []);

        $rows = [];
        $cursor = CarbonImmutable::parse($period['start'])->startOfDay();
        $end = CarbonImmutable::parse($period['end'])->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $date = $cursor->toDateString();
            $rows[] = [
                'date' => $date,
                'spend' => round((float) ($spendByDate[$date] ?? 0), 2),
                'leads_salesforce' => isset($attributionByDate[$date]) ? count($attributionByDate[$date]) : 0,
            ];
            $cursor = $cursor->addDay();
        }

        return $rows;
    }

    private function dailyReservationsSales(array $filters, array $period): array
    {
        $query = DB::table('campaign_lead_attributions as cla')
            ->leftJoin('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at']);

        $this->applyLeadAttributionFilters($query, $filters, 'cla');

        if (filled($filters['campaign_source_type'] ?? null)) {
            if ($filters['campaign_source_type'] === 'platform_campaign') {
                $query->where('cla.platform', '<>', 'salesforce');
            } else {
                $query->where('cla.platform', 'salesforce');
            }
        }

        $this->applyCampaignContextFilter($query, $filters, 'cla');

        $rowsByDate = (clone $query)
            ->select([
                'cla.interest_functional_created_at',
                'cla.opportunity_id',
                'cla.has_reservation',
                'cla.has_sale',
                'cla.has_purchase',
                'cla.campaign_type',
                'so.is_deleted as opportunity_is_deleted',
                'so.deletion_detection_source as opportunity_deletion_source',
            ])
            ->get()
            ->reduce(function (array $carry, object $row): array {
                $metricDate = $this->reportDateTime($row->interest_functional_created_at)?->toDateString();

                if ($metricDate === null) {
                    return $carry;
                }

                if ($this->isConfirmedDeletedOpportunityRow($row)) {
                    return $carry;
                }

                if (filled($row->opportunity_id)) {
                    $opportunityId = (string) $row->opportunity_id;
                    $carry[$metricDate]['reservations_keys'] ??= [];
                    $carry[$metricDate]['sales_keys'] ??= [];
                    $carry[$metricDate]['purchases_keys'] ??= [];

                    if ((bool) $row->has_reservation) {
                        $carry[$metricDate]['reservations_keys'][$opportunityId] = true;
                    }

                    if ($this->isSaleAttributionRow($row)) {
                        $carry[$metricDate]['sales_keys'][$opportunityId] = true;
                    }

                    if ($this->isPurchaseAttributionRow($row)) {
                        $carry[$metricDate]['purchases_keys'][$opportunityId] = true;
                    }
                }

                return $carry;
            }, []);

        $rows = [];
        $cursor = CarbonImmutable::parse($period['start'])->startOfDay();
        $end = CarbonImmutable::parse($period['end'])->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $date = $cursor->toDateString();
            $rows[] = [
                'date' => $date,
                'reservations' => isset($rowsByDate[$date]['reservations_keys']) ? count($rowsByDate[$date]['reservations_keys']) : 0,
                'sales' => isset($rowsByDate[$date]['sales_keys']) ? count($rowsByDate[$date]['sales_keys']) : 0,
                'purchases' => isset($rowsByDate[$date]['purchases_keys']) ? count($rowsByDate[$date]['purchases_keys']) : 0,
            ];
            $cursor = $cursor->addDay();
        }

        return $rows;
    }

    private function funnelChart(array $totals, string $context = 'venta', string $businessScope = CampaignBusinessScope::HR_MOTOR): array
    {
        $base = [
            ['label' => 'Impresiones', 'value' => (int) ($totals['impressions'] ?? 0)],
            ['label' => 'Clicks', 'value' => (int) ($totals['clicks'] ?? 0)],
            ['label' => 'Intereses Salesforce', 'value' => (int) ($totals['leads_salesforce'] ?? 0)],
        ];

        if (! CampaignBusinessScope::hasCommercialMetrics($businessScope)) {
            return $base;
        }

        $steps = match ($context) {
            'tasacion' => [
                ['label' => 'Oportunidades', 'value' => (int) ($totals['opportunities'] ?? 0)],
                ['label' => 'Compras', 'value' => (int) ($totals['purchases'] ?? 0)],
            ],
            'exposicion' => [
                ['label' => 'Oportunidades', 'value' => (int) ($totals['opportunities'] ?? 0)],
            ],
            'branding' => [
                ['label' => 'Oportunidades', 'value' => (int) ($totals['opportunities'] ?? 0)],
            ],
            default => [
                ['label' => 'Oportunidades', 'value' => (int) ($totals['opportunities'] ?? 0)],
                ['label' => 'Reservas', 'value' => (int) ($totals['reservations'] ?? 0)],
                ['label' => 'Ventas', 'value' => (int) ($totals['sales'] ?? 0)],
            ],
        };

        if (in_array($context, ['all', 'todas', '', null, 'otros'], true)) {
            $steps = [
                ['label' => 'Oportunidades', 'value' => (int) ($totals['opportunities'] ?? 0)],
                ['label' => 'Resultados', 'value' => (int) ($totals['result_count'] ?? 0)],
            ];
        }

        return array_merge($base, $steps);
    }

    private function distinctAttributionTotalsForRows(array $rows, array $filters, array $period): array
    {
        $includeAccount = (bool) ($filters['business_scope_explicit'] ?? false);
        $visibleRowKeys = array_fill_keys(array_map(fn (array $row): string => $this->rowKey($row, $includeAccount), $rows), true);

        if ($visibleRowKeys === []) {
            return [
                'leads_salesforce' => 0,
                'opportunities' => 0,
                'reservations' => 0,
                'live_reservations' => 0,
                'fallen_reservations' => 0,
                'sales' => 0,
                'sale_amount' => null,
                'appraisals_generated' => 0,
                'purchases' => 0,
                'appraisal_amount' => null,
            ];
        }

        $query = DB::table('campaign_lead_attributions as cla')
            ->leftJoinSub($this->canonicalCampaignAttributionSubquery(), 'ca', function ($join): void {
                $join->on('ca.interest_id', '=', 'cla.interest_id')
                    ->on('ca.platform', '=', 'cla.platform');
            })
            ->leftJoin('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at']);

        $this->applyLeadAttributionFilters($query, $filters, 'cla');

        if (filled($filters['campaign_source_type'] ?? null)) {
            if ($filters['campaign_source_type'] === 'platform_campaign') {
                $query->where('cla.platform', '<>', 'salesforce');
            } else {
                $query->where('cla.platform', 'salesforce');
            }
        }

        $this->applyCampaignContextFilter($query, $filters, 'cla');

        $leadIds = [];
        $opportunities = [];

        $query
            ->select([
                'cla.id',
                'cla.platform',
                DB::raw((($filters['business_scope_explicit'] ?? false)
                    ? 'COALESCE(cla.account_id, ca.account_id)'
                    : 'NULL').' as account_id'),
                'cla.campaign_id',
                'cla.campaign_name',
                'cla.source_campaign_name',
                'cla.campaign_acquired',
                'cla.campaign_type',
                'cla.campaign_source_type',
                'cla.interest_id',
                'cla.opportunity_id',
                'cla.has_opportunity',
                'cla.has_reservation',
                'cla.has_sale',
                'cla.has_purchase',
                'cla.sold_amount',
                'so.opo_for_importe_total',
                'so.is_deleted as opportunity_is_deleted',
                'so.deletion_detection_source as opportunity_deletion_source',
            ])
            ->orderBy('cla.id')
            ->chunkById(1000, function ($chunk) use (&$leadIds, &$opportunities, $visibleRowKeys, $includeAccount): void {
                foreach ($chunk as $row) {
                    $identity = $this->rowKey($this->attributionIdentityRow($row), $includeAccount);

                    if (! isset($visibleRowKeys[$identity])) {
                        continue;
                    }

                    if (filled($row->interest_id)) {
                        $leadIds[(string) $row->interest_id] = true;
                    }

                    if ($this->isConfirmedDeletedOpportunityRow($row)) {
                        continue;
                    }

                    if (! filled($row->opportunity_id)) {
                        continue;
                    }

                    $opportunityId = (string) $row->opportunity_id;
                    $saleAmount = null;

                    if ($this->isSaleAttributionRow($row)) {
                        $fallbackAmount = (float) ($row->opo_for_importe_total ?? 0);
                        $saleAmount = $row->sold_amount !== null
                            ? (float) $row->sold_amount
                            : ($fallbackAmount > 0 ? $fallbackAmount : null);
                    }

                    $purchaseAmount = $this->isPurchaseAttributionRow($row)
                        ? abs((float) ($row->opo_for_importe_total ?? 0))
                        : null;

                    $opportunities[$opportunityId] ??= [
                        'has_opportunity' => false,
                        'has_reservation' => false,
                        'has_live_reservation' => false,
                        'has_fallen_reservation' => false,
                        'has_sale' => false,
                        'has_appraisal_generated' => false,
                        'has_purchase' => false,
                        'sale_amount' => null,
                        'appraisal_amount' => null,
                    ];

                    $isSale = $this->isSaleAttributionRow($row);
                    $isTasacion = ($row->campaign_type ?? null) === 'tasacion';

                    $opportunities[$opportunityId]['has_opportunity'] = $opportunities[$opportunityId]['has_opportunity'] || (bool) $row->has_opportunity;
                    $opportunities[$opportunityId]['has_reservation'] = $opportunities[$opportunityId]['has_reservation'] || (bool) $row->has_reservation;
                    $opportunities[$opportunityId]['has_live_reservation'] = $opportunities[$opportunityId]['has_live_reservation']
                        || ((bool) $row->has_reservation && ($isTasacion || ! $isSale));
                    $opportunities[$opportunityId]['has_fallen_reservation'] = $opportunities[$opportunityId]['has_fallen_reservation']
                        || ((bool) $row->has_reservation && ! $isTasacion && $isSale);
                    $opportunities[$opportunityId]['has_sale'] = $opportunities[$opportunityId]['has_sale'] || $isSale;
                    $opportunities[$opportunityId]['has_appraisal_generated'] = $opportunities[$opportunityId]['has_appraisal_generated']
                        || ((bool) $row->has_opportunity && $isTasacion);
                    $opportunities[$opportunityId]['has_purchase'] = $opportunities[$opportunityId]['has_purchase'] || $this->isPurchaseAttributionRow($row);

                    if ($saleAmount !== null && $opportunities[$opportunityId]['sale_amount'] === null) {
                        $opportunities[$opportunityId]['sale_amount'] = $saleAmount;
                    }

                    if ($purchaseAmount !== null && $opportunities[$opportunityId]['appraisal_amount'] === null) {
                        $opportunities[$opportunityId]['appraisal_amount'] = $purchaseAmount;
                    }
                }
            }, 'cla.id', 'id');

        $saleAmounts = array_values(array_filter(array_map(
            static fn (array $row): ?float => $row['has_sale'] && $row['sale_amount'] !== null ? (float) $row['sale_amount'] : null,
            $opportunities
        ), static fn (?float $value): bool => $value !== null));
        $appraisalAmounts = array_values(array_filter(array_map(
            static fn (array $row): ?float => $row['has_purchase'] && $row['appraisal_amount'] !== null ? (float) $row['appraisal_amount'] : null,
            $opportunities
        ), static fn (?float $value): bool => $value !== null));

        return [
            'leads_salesforce' => count($leadIds),
            'opportunities' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_opportunity'])),
            'reservations' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_reservation'])),
            'live_reservations' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_live_reservation'])),
            'fallen_reservations' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_fallen_reservation'])),
            'sales' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_sale'])),
            'sale_amount' => $saleAmounts !== [] ? round(array_sum($saleAmounts), 2) : null,
            'appraisals_generated' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_appraisal_generated'])),
            'purchases' => count(array_filter($opportunities, static fn (array $row): bool => $row['has_purchase'])),
            'appraisal_amount' => $appraisalAmounts !== [] ? round(array_sum($appraisalAmounts), 2) : null,
        ];
    }

    private function attributionIdentityRow(object $row): array
    {
        $identity = $this->normalizeDashboardRow([
            'platform' => $row->platform,
            'account_id' => $row->account_id ?? null,
            'campaign_id' => $row->campaign_id,
            'campaign_name' => $row->campaign_name,
            'campaign_acquired' => $row->campaign_acquired,
            'source_campaign_name' => $row->source_campaign_name ?: $row->campaign_acquired,
            'campaign_type' => $row->campaign_type,
            'campaign_source_type' => $row->campaign_source_type
                ?? ($row->platform === 'salesforce' ? 'salesforce_campaign_without_spend' : 'platform_campaign'),
        ]);

        $identity['campaign_source_type'] = $this->deriveSourceType($identity);

        return $identity;
    }

    private function platformBars(array $rows, string $businessScope = CampaignBusinessScope::HR_MOTOR): array
    {
        return collect($rows)
            ->filter(fn (array $row): bool => in_array(($row['platform'] ?? null), ['google_ads', 'meta'], true))
            ->groupBy('platform')
            ->map(function ($items, string $platform) use ($businessScope): array {
                $spend = round((float) $items->sum('spend'), 2);
                $leads = (int) $items->sum('leads_salesforce');
                $opportunities = (int) $items->sum('opportunities');
                $purchases = (int) $items->sum('purchases');
                $sales = (int) $items->sum('sales');
                $resultCount = $this->resultCountForRows($items->all());
                $resultLabel = $this->resultLabelForContext($this->contextForRows($items->all()));

                $bar = [
                    'platform' => $platform,
                    'spend' => $spend,
                    'impressions' => (int) $items->sum('impressions'),
                    'clicks' => (int) $items->sum('clicks'),
                    'leads_salesforce' => $leads,
                    'opportunities' => $opportunities,
                    'reservations' => (int) $items->sum('reservations'),
                    'sales' => $sales,
                    'purchases' => $purchases,
                    'result_label' => $resultLabel,
                    'result_count' => $resultCount,
                    'cost_per_lead' => $this->divide($spend, $leads),
                    'cost_per_opportunity' => $this->divide($spend, $opportunities),
                    'cost_per_purchase' => $this->divide($spend, $purchases),
                    'cost_per_sale' => $this->divide($spend, $sales),
                    'cost_per_result' => $this->divide($spend, $resultCount),
                    'lead_to_purchase' => $this->divide($purchases, $leads),
                ];

                return $this->applyBusinessScopeCapabilities($bar, $businessScope);
            })
            ->sortByDesc('spend')
            ->values()
            ->all();
    }

    private function reviewCampaigns(array $rows, array $filters): array
    {
        // Presentation block only: exclude non-advertising rows before benchmarks.
        $rows = array_values(array_filter($rows, fn (array $row): bool => in_array($row['platform'] ?? null, ['meta', 'google_ads'], true)
            && ! in_array($row['campaign_source_type'] ?? null, ['salesforce_campaign_without_spend', 'salesforce_origin'], true)
            && is_numeric($row['spend'] ?? null)
            && is_finite((float) $row['spend'])
            && (float) $row['spend'] > 0
        ));
        $avgCostByType = collect($rows)
            ->groupBy(fn (array $row) => $this->campaignType($row))
            ->map(function ($items): ?float {
                $costs = $items
                    ->map(fn (array $row) => $this->costPerResultForRow($row))
                    ->filter(fn ($value) => $value !== null && $value > 0);

                return $costs->isNotEmpty() ? round((float) $costs->avg(), 4) : null;
            })
            ->all();

        return collect($rows)
            ->map(function (array $row) use ($avgCostByType): ?array {
                if ($this->campaignTypeResolver->isStoreVisitCampaign($row['campaign_name'] ?? null)) {
                    return null;
                }

                $spend = (float) ($row['spend'] ?? 0);
                $clicks = (int) ($row['clicks'] ?? 0);
                $leads = (int) ($row['leads_salesforce'] ?? 0);
                $opportunities = (int) ($row['opportunities'] ?? 0);
                $resultCount = $this->resultCountForRow($row);
                $costPerResult = $this->costPerResultForRow($row);
                $type = $this->campaignType($row);
                $avgCost = $avgCostByType[$type] ?? null;

                if ($spend > 100 && $leads === 0) {
                    return $this->reviewRow($row, 'Revisar tracking', 'inversión superior a 100 € y cero Interests', 'Intereses Salesforce', $leads, $costPerResult, $resultCount);
                }

                if ($clicks > 300 && $leads <= 1) {
                    return $this->reviewRow($row, 'Revisar conversión', 'más de 300 clicks e Interests bajos o nulos', 'Intereses Salesforce', $leads, $costPerResult, $resultCount);
                }

                if ($leads > 0 && $opportunities === 0) {
                    return $this->reviewRow($row, 'Revisar calidad', 'hay Interests Salesforce pero no oportunidades', 'Intereses / oportunidades', sprintf('%d / %d', $leads, $opportunities), $costPerResult, $resultCount);
                }

                if ($opportunities > 0 && $resultCount === 0) {
                    return $this->reviewRow($row, 'Revisar cierre', 'hay oportunidades pero no hay resultado final', 'Oportunidades / resultado', sprintf('%d / %d', $opportunities, $resultCount), $costPerResult, $resultCount);
                }

                if ($avgCost !== null && $costPerResult !== null && $costPerResult > ($avgCost * 2)) {
                    return $this->reviewRow($row, 'Coste alto', 'coste por resultado por encima del doble de la media del tipo', 'Coste por resultado', $costPerResult, $costPerResult, $resultCount);
                }

                if (! $this->campaignIsActive($row) && ($spend > 0 || $leads > 0 || $resultCount > 0)) {
                    return $this->reviewRow($row, 'Revisar estado', 'campana inactiva con inversion o resultados recientes', 'Resultado', $resultCount ?: $leads, $costPerResult, $resultCount);
                }

                return null;
            })
            ->filter()
            ->sortByDesc(fn (array $row) => $row['economic_impact'] ?? 0)
            ->take(8)
            ->values()
            ->all();
    }

    private function reviewRow(array $row, string $reason, string $detail, string $metric, string|float|int|null $value, float|int|null $costPerResult = null, ?int $resultCount = null): array
    {
        return [
            'campaign' => $this->displayCampaign($row),
            'campaign_name' => $row['campaign_name'] ?? null,
            'campaign_id' => $row['campaign_id'] ?? null,
            'platform' => $row['platform'] ?? null,
            'campaign_type' => $row['campaign_type'] ?? null,
            'reason' => $reason,
            'detail' => $detail,
            'metric' => $metric,
            'value' => $value,
            'cost_per_result' => $costPerResult,
            'result_count' => $resultCount,
            'economic_impact' => round((float) ($row['spend'] ?? 0), 2),
            'spend' => round((float) ($row['spend'] ?? 0), 2),
        ];
    }

    private function sourceReconciliation(array $filters, array $period): array
    {
        $query = DB::table('campaign_lead_attributions as cla')
            ->leftJoin('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at']);
        $filtersWithoutSource = array_merge($filters, ['campaign_source_type' => '']);
        $this->applyLeadAttributionFilters($query, $filtersWithoutSource, 'cla');
        $this->applyCampaignContextFilter($query, $filtersWithoutSource, 'cla');

        $sets = [
            'platform' => ['leads' => [], 'opportunities' => [], 'results' => []],
            'salesforce_only' => ['leads' => [], 'opportunities' => [], 'results' => []],
        ];
        foreach ($query->get([
            'cla.interest_id', 'cla.opportunity_id', 'cla.platform', 'cla.campaign_type',
            'cla.has_opportunity', 'cla.has_sale', 'cla.has_purchase',
            'so.is_deleted as opportunity_is_deleted',
            'so.deletion_detection_source as opportunity_deletion_source',
        ]) as $row) {
            $source = $row->platform === 'salesforce' ? 'salesforce_only' : 'platform';
            if (filled($row->interest_id)) {
                $sets[$source]['leads'][(string) $row->interest_id] = true;
            }
            if ($this->isConfirmedDeletedOpportunityRow($row)) {
                continue;
            }
            if ((bool) $row->has_opportunity && filled($row->opportunity_id)) {
                $sets[$source]['opportunities'][(string) $row->opportunity_id] = true;
            }
            $isResult = ($row->campaign_type === 'tasacion' && (bool) $row->has_purchase)
                || ($row->campaign_type !== 'tasacion' && (bool) $row->has_sale);
            if ($isResult && filled($row->opportunity_id)) {
                $sets[$source]['results'][(string) $row->opportunity_id] = true;
            }
        }

        $result = [];
        foreach (['leads', 'opportunities', 'results'] as $metric) {
            $platform = array_keys($sets['platform'][$metric]);
            $salesforceOnly = array_keys($sets['salesforce_only'][$metric]);
            $result[$metric] = [
                'platform' => count($platform),
                'salesforce_only' => count($salesforceOnly),
                'total_distinct' => count(array_unique(array_merge($platform, $salesforceOnly))),
                'overlap' => count(array_intersect($platform, $salesforceOnly)),
            ];
        }

        return $result;
    }

    private function top(array $rows, string $key, bool $ascending = false, bool $requireValue = false): array
    {
        return collect($rows)
            ->when($requireValue, fn ($collection) => $collection->filter(fn (array $row) => $row[$key] !== null))
            ->sortBy($key, SORT_REGULAR, ! $ascending)
            ->take(5)
            ->values()
            ->all();
    }

    private function classification(array $rows, string $classification): array
    {
        return collect($rows)
            ->where('classification', $classification)
            ->sortByDesc('spend')
            ->take(5)
            ->values()
            ->all();
    }

    private function benchmarks(array $rows): array
    {
        $costs = collect($rows)->pluck('cost_per_sale')->filter(fn ($value) => $value !== null && $value > 0);
        $roas = collect($rows)->pluck('roas')->filter(fn ($value) => $value !== null && $value > 0);

        return [
            'avg_cost_per_sale' => $costs->isNotEmpty() ? round($costs->avg(), 4) : null,
            'avg_roas' => $roas->isNotEmpty() ? round($roas->avg(), 4) : null,
        ];
    }

    private function publicWarnings(array $totals): array
    {
        $overlap = (int) ($totals['lead_attribution_overlap'] ?? 0);

        if ($overlap === 0) {
            return [];
        }

        return [sprintf(
            'Las filas contienen %d apariciones adicionales de intereses atribuidos a más de una campaña. El KPI Intereses Salesforce usa IDs de interés únicos; la auditoría identifica los IDs solapados.',
            $overlap
        )];
    }

    private function warnings(array $rows, array $totals, array $period, array $filters): array
    {
        $warnings = $this->publicWarnings($totals);

        if (! filled(config('services.meta_ads.access_token')) || config('services.meta_ads.ad_account_ids') === []) {
            $warnings[] = 'Las credenciales de Meta Ads no estan configuradas. Se muestran datos disponibles de Salesforce y/o ultima inversion cacheada.';
        }

        if (! filled(config('services.google_ads.developer_token')) || config('services.google_ads.customer_ids') === []) {
            $warnings[] = 'Las credenciales de Google Ads no estan configuradas. Se muestran datos disponibles de Salesforce y/o ultima inversion cacheada.';
        }

        if (($totals['leads_salesforce'] ?? 0) > 0 && (float) ($totals['spend'] ?? 0) <= 0.0) {
            $warnings[] = 'Hay campanas Salesforce sin inversion asociada o procedencias sin coste. Revisar IDs/nombres de campana.';
        }

        if ((float) ($totals['spend'] ?? 0) > 0.0 && (int) ($totals['leads_salesforce'] ?? 0) === 0) {
            $warnings[] = 'Hay inversión de plataforma sin intereses Salesforce asociados.';
        }

        if (CampaignAttribution::query()->count() === 0) {
            $warnings[] = 'No hay atribuciones construidas para el periodo seleccionado.';
        }

        if (($totals['sales'] ?? 0) > 0 && ($totals['sale_amount'] ?? null) === null) {
            $warning = $this->saleAmountWarning($period, $filters);

            if ($warning !== null) {
                $warnings[] = $warning;
            }
        }

        $lastSyncedAt = $this->lastMetricSyncedAt();
        if ($lastSyncedAt === null) {
            $warnings[] = 'No hay inversion sincronizada todavia en campaign_platform_daily_metrics.';
        } elseif ($lastSyncedAt->lessThan(now()->subHours(36))) {
            $warnings[] = 'Los datos de inversion no se han actualizado en las ultimas 36 horas.';
        }

        $lastAttributionBuild = DB::table('campaign_lead_attributions')->max('updated_at');
        if ($lastAttributionBuild && $lastSyncedAt && CarbonImmutable::parse($lastAttributionBuild)->lessThan($lastSyncedAt)) {
            $warnings[] = 'Las metricas publicitarias son posteriores a la atribucion. Ejecuta campaigns:build-attribution antes de validar el panel.';
        }

        $lastInterestRun = app(InterestGenerationReader::class)->f2();
        if ($lastAttributionBuild && $lastInterestRun?->completed_at
            && CarbonImmutable::parse($lastAttributionBuild)->lessThan($lastInterestRun->completed_at)
            && $this->interestHasMaterialChangesSinceAttribution($period, $lastAttributionBuild)) {
            $warnings[] = 'Salesforce Interests se sincronizó después de la atribución. Reconstruye atribuciones para propagar cambios y lifecycle.';
        }

        return array_values(array_unique($warnings));
    }

    private function interestHasMaterialChangesSinceAttribution(array $period, string $lastAttributionBuild): bool
    {
        if (app(InterestGenerationReader::class)->query()
            ->where('functional_created_at', '>=', $period['start_at'])
            ->where('functional_created_at', '<', $period['end_at'])
            ->where('updated_at', '>', $lastAttributionBuild)
            ->exists()) {
            return true;
        }

        return DB::table('campaign_attributions as attribution')
            ->joinSub(app(InterestGenerationReader::class)->query(), 'interest', 'interest.salesforce_id', '=', 'attribution.interest_id')
            ->where('attribution.interest_functional_created_at', '>=', $period['start_at'])
            ->where('attribution.interest_functional_created_at', '<', $period['end_at'])
            ->where('interest.updated_at', '>', $lastAttributionBuild)
            ->exists();
    }

    private function saleAmountWarning(array $period, array $filters): ?string
    {
        if (! $this->saleAmountResolver->preferredColumnExists()) {
            return $this->saleAmountResolver->diagnosticMessage().' ROAS y ROI quedan sin dato hasta que exista ese campo local.';
        }

        $attributedSales = $this->attributionBase($period, $filters)
            ->where('has_sale', true)
            ->where(function ($query): void {
                $query->whereNull('campaign_type')->orWhere('campaign_type', '<>', 'tasacion');
            })
            ->count();

        if ($attributedSales === 0) {
            return null;
        }

        $attributedSalesWithAmount = $this->attributedSalesWithResolvedAmount($period, $filters, 'count');

        if ($attributedSalesWithAmount > 0) {
            return null;
        }

        $salesWithLocalOpportunity = $this->attributionBase($period, $filters)
            ->join('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
            ->whereRaw($this->reportableOpportunitySql('so'))
            ->where('cla.has_sale', true)
            ->where(function ($query): void {
                $query
                    ->whereNull('cla.campaign_type')
                    ->orWhere('cla.campaign_type', '<>', 'tasacion');
            })
            ->count();

        if ($salesWithLocalOpportunity === 0) {
            return 'Hay ventas atribuidas sin oportunidad local asociada. Revisar cruce opportunity_id.';
        }

        $synchronizedPositiveAmounts = DB::table('salesforce_opportunities')
            ->whereRaw($this->reportableOpportunitySql())
            ->where('opo_for_importe_total', '>', 0)
            ->count();

        if ($synchronizedPositiveAmounts === 0) {
            return 'La columna opo_for_importe_total existe, pero no contiene importes sincronizados. Revisar sync de Opportunity.OPO_FOR_Importe_total__c.';
        }

        if ($this->attributedSalesWithOpportunityAmount($period, $filters, 'opo_for_importe_total', 'count') > 0) {
            return null;
        }

        return $this->saleAmountResolver->emptyAmountsMessage();
    }

    private function attributionBase(array $period, array $filters)
    {
        $query = DB::table('campaign_lead_attributions as cla')
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at']);

        $this->applyLeadAttributionFilters($query, $filters, 'cla');
        $this->applyCampaignContextFilter($query, $filters, 'cla');

        return $query;
    }

    private function diagnostics(array $rows, array $period, array $filters): array
    {
        $attributionBase = DB::table('campaign_lead_attributions')
            ->where('interest_functional_created_at', '>=', $period['start_at'])
            ->where('interest_functional_created_at', '<', $period['end_at']);
        $this->applyBusinessScopeFilter($attributionBase, $filters);
        $legacyAttributionBase = DB::table('campaign_attributions')
            ->where('interest_functional_created_at', '>=', $period['start_at'])
            ->where('interest_functional_created_at', '<', $period['end_at']);
        $this->applyBusinessScopeFilter($legacyAttributionBase, $filters);
        $metaMetricRows = DB::table('campaign_platform_daily_metrics')->where('platform', 'meta');
        $googleMetricRows = DB::table('campaign_platform_daily_metrics')->where('platform', 'google_ads');
        $this->applyBusinessScopeFilter($metaMetricRows, $filters);
        $this->applyBusinessScopeFilter($googleMetricRows, $filters);
        $rowCollection = collect($rows);

        return [
            'last_meta_sync' => DB::table('campaign_platform_daily_metrics')->where('platform', 'meta')->max('synced_at'),
            'last_google_sync' => DB::table('campaign_platform_daily_metrics')->where('platform', 'google_ads')->max('synced_at'),
            'last_attribution_build' => DB::table('campaign_lead_attributions')->max('updated_at'),
            'meta_metric_rows' => $metaMetricRows->count(),
            'google_metric_rows' => $googleMetricRows->count(),
            'salesforce_leads_with_campaign_period' => $this->leadsWithAcquisitionNotNull($period, $filters),
            'valid_candidate_leads' => (clone $attributionBase)->count(),
            'built_attributions' => (clone $attributionBase)->count(),
            'campaigns_spend_without_salesforce_leads' => $rowCollection->filter(fn (array $row) => (float) $row['spend'] > 0 && (int) $row['leads_salesforce'] === 0)->count(),
            'campaigns_salesforce_without_spend' => $rowCollection->filter(fn (array $row) => (int) $row['leads_salesforce'] > 0 && (float) $row['spend'] <= 0.0)->count(),
            'campaigns_matched_by_id' => $rowCollection->filter(fn (array $row) => str_contains((string) ($row['match_status'] ?? ''), 'ID'))->count(),
            'campaigns_matched_by_name' => $rowCollection->filter(fn (array $row) => str_contains((string) ($row['match_status'] ?? ''), 'nombre'))->count(),
            'platform_campaigns' => $rowCollection->where('campaign_source_type', 'platform_campaign')->count(),
            'salesforce_origins' => (clone $legacyAttributionBase)->where('campaign_source_type', 'salesforce_origin')->count(),
            'salesforce_campaigns_without_spend' => (clone $legacyAttributionBase)->where('campaign_source_type', 'salesforce_campaign_without_spend')->count(),
            'crossed_campaigns' => $rowCollection->filter(fn (array $row) => str_starts_with((string) ($row['match_status'] ?? ''), 'Cruzada por'))->count(),
            'campaigns_without_crossing' => $rowCollection->filter(fn (array $row) => ! str_starts_with((string) ($row['match_status'] ?? ''), 'Cruzada por'))->count(),
            'leads_platform_campaigns' => $rowCollection->where('campaign_source_type', 'platform_campaign')->sum('leads_salesforce'),
            'leads_salesforce_origins' => (clone $legacyAttributionBase)->where('campaign_source_type', 'salesforce_origin')->count(),
            'attributed_sales' => $rowCollection->sum('sales'),
            'sales_with_amount_available' => $rowCollection->filter(fn (array $row) => (int) ($row['sales'] ?? 0) > 0 && ($row['sale_amount'] ?? null) !== null)->sum('sales'),
            'opportunities_cv_signed' => DB::table('salesforce_opportunities')->whereRaw($this->reportableOpportunitySql())->where('cv_signed', true)->count(),
            'attributed_sales_with_amount' => $this->attributedSalesWithResolvedAmount($period, $filters, 'count'),
            'attributed_sales_amount_sum' => $this->attributedSalesWithResolvedAmount($period, $filters, 'sum'),
            'sales_with_opo_for_importe_total' => $this->attributedSalesWithOpportunityAmount($period, $filters, 'opo_for_importe_total', 'count'),
            'sum_opo_for_importe_total_sales' => $this->attributedSalesWithOpportunityAmount($period, $filters, 'opo_for_importe_total', 'sum'),
            'sales_with_amount' => $this->attributedSalesWithOpportunityAmount($period, $filters, 'amount', 'count'),
            'sum_amount_sales' => $this->attributedSalesWithOpportunityAmount($period, $filters, 'amount', 'sum'),
            'amount_field_status' => $this->opportunityAmountFieldStatus('opo_for_importe_total'),
            'opo_for_importe_total_field_status' => $this->opportunityAmountFieldStatus('opo_for_importe_total'),
            'amount_fallback_field_status' => $this->opportunityAmountFieldStatus('amount'),
            'sale_amount_field_used' => $this->saleAmountFieldUsed($period, $filters),
            'candidates_with_campaign_acquired' => (clone $attributionBase)->whereNotNull('campaign_acquired')->where('campaign_acquired', '<>', '')->count(),
            'candidates_only_source_medium' => (clone $attributionBase)
                ->where('platform', 'salesforce')
                ->count(),
            'candidates_with_acquired_id' => (clone $attributionBase)->whereNotNull('acquired_id')->where('acquired_id', '<>', '')->count(),
            'candidates_with_content_acquired' => (clone $attributionBase)->whereNotNull('content_acquired')->where('content_acquired', '<>', '')->count(),
            'match_ad_id' => (clone $legacyAttributionBase)->where('attribution_method', 'ad_id_match')->count(),
            'match_adset_or_adgroup' => (clone $legacyAttributionBase)->where('attribution_method', 'adset_or_adgroup_id_match')->count(),
            'match_campaign_id' => (clone $legacyAttributionBase)->where('attribution_method', 'campaign_id_match')->count(),
            'match_campaign_name_exact' => (clone $legacyAttributionBase)->where(function ($query): void {
                $query->where('attribution_method', 'campaign_name_exact_match')
                    ->orWhere(function ($legacy): void {
                        $legacy->where('attribution_method', 'campaign_name_match')->where('attribution_confidence', 'medium');
                    });
            })->count(),
            'match_campaign_name_flexible' => (clone $legacyAttributionBase)->where(function ($query): void {
                $query->where('attribution_method', 'campaign_name_flexible_match')
                    ->orWhere(function ($legacy): void {
                        $legacy->where('attribution_method', 'campaign_name_match')->where('attribution_confidence', 'low');
                    });
            })->count(),
            'salesforce_only_by_campaign' => (clone $legacyAttributionBase)->where('campaign_source_type', 'salesforce_campaign_without_spend')->count(),
            'salesforce_only_by_origin' => (clone $legacyAttributionBase)->where('campaign_source_type', 'salesforce_origin')->count(),
        ];
    }

    /** Last verified operational runs for diagnostics; no provider calls or per-campaign reads. */
    private function campaignSyncOperations(): array
    {
        $tasks = [
            'meta' => 'campaigns-sync-meta',
            'google' => 'campaigns-sync-google',
            'interest' => 'salesforce-sync-interest-operational-current',
        ];
        $states = DB::table('operational_task_states as state')
            ->leftJoin('operational_task_runs as success', 'success.id', '=', 'state.last_success_id')
            ->leftJoin('operational_task_runs as latest', 'latest.id', '=', 'state.last_run_id')
            ->whereIn('state.task_key', array_values($tasks))
            ->select('state.task_key', 'success.task_key as success_task', 'success.status as success_status',
                'success.exit_code as success_exit_code', 'success.finished_at as success_finished_at',
                'latest.task_key as latest_task', 'latest.status as latest_status')
            ->get()->keyBy('task_key');
        $result = [];

        foreach ($tasks as $platform => $task) {
            $state = $states->get($task);
            $verified = $state?->success_task === $task && $state?->success_status === 'success'
                && (int) $state?->success_exit_code === 0 && $state?->success_finished_at !== null;
            $result[$platform.'_sync_operation'] = [
                'verified_at' => $verified ? CarbonImmutable::parse($state->success_finished_at, 'UTC')->toIso8601String() : null,
                'last_attempt_status' => $state?->latest_task === $task
                    && in_array($state?->latest_status, ['success', 'failed', 'queued', 'running', 'skipped', 'unknown'], true)
                        ? $state->latest_status : null,
            ];
        }

        $interestState = $states->get($tasks['interest']);
        $interestVerified = $interestState?->success_task === $tasks['interest']
            && $interestState?->success_status === 'success'
            && (int) $interestState?->success_exit_code === 0
            && $interestState?->success_finished_at !== null;
        $result['interest_sync_operation'] = [
            'verified_at' => $interestVerified ? CarbonImmutable::parse($interestState->success_finished_at, 'UTC')->toIso8601String() : null,
            'last_attempt_status' => $interestState?->latest_task === $tasks['interest']
                && in_array($interestState?->latest_status, ['success', 'failed', 'queued', 'running', 'skipped', 'unknown'], true)
                    ? $interestState->latest_status : null,
        ];
        $result['last_interest_monthly_sync'] = $result['interest_sync_operation']['verified_at'];

        if (Schema::hasTable('campaign_operational_runs')) {
            $run = DB::table('campaign_operational_runs')
                ->where('status', 'completed')
                ->orderByDesc('completed_at')
                ->orderByDesc('id')
                ->first(['id', 'month_key', 'completed_at', 'interest_cutoff_at', 'opportunity_coverage_complete', 'incidents_count']);
            $result['last_attribution_build'] = $run?->completed_at !== null
                ? CarbonImmutable::parse($run->completed_at, 'UTC')->toIso8601String() : null;
            $result['attribution_month'] = $run?->month_key;
            $result['attribution_run_id'] = $run?->id !== null ? (int) $run->id : null;
            $result['attribution_cutoff_at'] = $run?->interest_cutoff_at;
            $result['attribution_coverage'] = $run === null ? null : [
                'opportunity_complete' => (bool) $run->opportunity_coverage_complete,
                'incidents' => (int) $run->incidents_count,
            ];
        }

        return $result;
    }

    private function opportunityAmountFieldStatus(string $column): string
    {
        if (! Schema::hasColumn('salesforce_opportunities', $column)) {
            return 'missing';
        }

        $cvSigned = DB::table('salesforce_opportunities')->whereRaw($this->reportableOpportunitySql())->where('cv_signed', true);
        $cvSignedCount = (clone $cvSigned)->count();
        $cvSignedWithAmount = (clone $cvSigned)->where($column, '>', 0)->count();

        if ($cvSignedCount > 0 && $cvSignedWithAmount === 0) {
            return 'exists_but_zero';
        }

        return 'exists_with_values';
    }

    private function attributedSalesWithOpportunityAmount(array $period, array $filters, string $column, string $aggregate): int|float
    {
        if (! Schema::hasColumn('salesforce_opportunities', $column)) {
            return $aggregate === 'sum' ? 0.0 : 0;
        }

        $query = DB::table('campaign_lead_attributions as cla')
            ->join('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
            ->whereRaw($this->reportableOpportunitySql('so'))
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at'])
            ->where('cla.has_sale', true)
            ->where(function ($subQuery): void {
                $subQuery->whereNull('cla.campaign_type')->orWhere('cla.campaign_type', '<>', 'tasacion');
            })
            ->where("so.{$column}", '>', 0);

        $this->applyLeadAttributionFilters($query, $filters, 'cla');
        $this->applyCampaignContextFilter($query, $filters, 'cla');

        return $aggregate === 'sum'
            ? round((float) $query->sum("so.{$column}"), 2)
            : $query->count();
    }

    private function attributedSalesWithResolvedAmount(array $period, array $filters, string $aggregate): int|float
    {
        $query = DB::table('campaign_lead_attributions as cla')
            ->leftJoin('salesforce_opportunities as so', 'so.salesforce_id', '=', 'cla.opportunity_id')
            ->whereRaw($this->reportableOpportunitySql('so'))
            ->where('cla.interest_functional_created_at', '>=', $period['start_at'])
            ->where('cla.interest_functional_created_at', '<', $period['end_at'])
            ->where('cla.has_sale', true)
            ->where(function ($subQuery): void {
                $subQuery->whereNull('cla.campaign_type')->orWhere('cla.campaign_type', '<>', 'tasacion');
            });

        $this->applyLeadAttributionFilters($query, $filters, 'cla');
        $this->applyCampaignContextFilter($query, $filters, 'cla');

        $fallbackSql = 'NULL';

        if (Schema::hasColumn('salesforce_opportunities', 'opo_for_importe_total')) {
            $fallbackSql = 'CASE WHEN COALESCE(so.opo_for_importe_total, 0) > 0 THEN so.opo_for_importe_total ELSE NULL END';
        }

        if (Schema::hasColumn('salesforce_opportunities', 'amount')) {
            $fallbackSql = $fallbackSql === 'NULL'
                ? 'CASE WHEN COALESCE(so.amount, 0) > 0 THEN so.amount ELSE NULL END'
                : "COALESCE({$fallbackSql}, CASE WHEN COALESCE(so.amount, 0) > 0 THEN so.amount ELSE NULL END)";
        }

        $resolvedAmountSql = "COALESCE(cla.sold_amount, {$fallbackSql})";

        if ($aggregate === 'sum') {
            return round((float) ($query->whereRaw("{$resolvedAmountSql} > 0")->sum(DB::raw($resolvedAmountSql)) ?? 0), 2);
        }

        return (clone $query)->whereRaw("{$resolvedAmountSql} > 0")->count();
    }

    private function saleAmountFieldUsed(array $period, array $filters): string
    {
        if ($this->attributedSalesWithOpportunityAmount($period, $filters, 'opo_for_importe_total', 'count') > 0) {
            return 'opo_for_importe_total';
        }

        if ($this->attributedSalesWithOpportunityAmount($period, $filters, 'amount', 'count') > 0) {
            return 'amount';
        }

        return 'none';
    }

    private function leadsWithAcquisitionNotNull(array $period, array $filters): int
    {
        return $this->attributionBase($period, $filters)
            ->where(function ($query): void {
                foreach ([
                    'campaign_acquired',
                    'acquired_id',
                    'content_acquired',
                    'source_acquired',
                    'medium_acquired',
                ] as $field) {
                    $query->orWhere(function ($subQuery) use ($field): void {
                        $subQuery->whereNotNull($field)->where($field, '<>', '');
                    });
                }
            })
            ->count();
    }

    private function applyMetricFilters($query, array $filters): void
    {
        if (filled($filters['campaign_source_type'] ?? null) && $filters['campaign_source_type'] !== 'platform_campaign') {
            $query->whereRaw('1 = 0');
        }

        foreach (['platform', 'account_id', 'campaign_id'] as $field) {
            if (filled($filters[$field] ?? null)) {
                $query->where($field, $filters[$field]);
            }
        }

        $this->applyBusinessScopeFilter($query, $filters);

        $campaignNames = $filters['campaign_name'] ?? [];

        if (is_array($campaignNames) && count($campaignNames) > 0) {
            $query->whereIn('campaign_name', $campaignNames);
        } elseif (filled($campaignNames ?? null)) {
            $query->where('campaign_name', $campaignNames);
        }

        if (filled($filters['campaign_status'] ?? null)) {
            $query->where(function ($subQuery) use ($filters): void {
                if ($filters['campaign_status'] === 'active') {
                    $subQuery
                        ->where(function ($active): void {
                            $active->where('platform', 'google_ads')->where('campaign_status', 'ENABLED');
                        })
                        ->orWhere(function ($active): void {
                            $active->where('platform', 'meta')->where('campaign_effective_status', 'ACTIVE');
                        });

                    return;
                }

                $subQuery
                    ->where(function ($inactive): void {
                        $inactive->where('platform', 'google_ads')->where(function ($status): void {
                            $status->whereNull('campaign_status')->orWhere('campaign_status', '<>', 'ENABLED');
                        });
                    })
                    ->orWhere(function ($inactive): void {
                        $inactive->where('platform', 'meta')->where(function ($status): void {
                            $status->whereNull('campaign_effective_status')->orWhere('campaign_effective_status', '<>', 'ACTIVE');
                        });
                    });
            });
        }

        if (filled($filters['search'] ?? null)) {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($subQuery) use ($search): void {
                $subQuery
                    ->where('campaign_id', 'like', $search)
                    ->orWhere('campaign_name', 'like', $search);
            });
        }
    }

    private function applyAttributionFilters($query, array $filters, ?string $alias = null): void
    {
        $column = fn (string $field): string => $alias ? "{$alias}.{$field}" : $field;

        foreach ([
            'platform',
            'account_id',
            'campaign_source_type',
            'source_acquired',
            'medium_acquired',
            'campaign_acquired',
            'campaign_id',
            'interest_status',
            'vehicle_interest',
        ] as $field) {
            if (filled($filters[$field] ?? null)) {
                $query->where($column($field), $filters[$field]);
            }
        }

        $campaignNames = $filters['campaign_name'] ?? [];

        if (is_array($campaignNames) && count($campaignNames) > 0) {
            $query->whereIn($column('campaign_name'), $campaignNames);
        } elseif (filled($campaignNames ?? null)) {
            $query->where($column('campaign_name'), $campaignNames);
        }

        if (filled($filters['delegation'] ?? null)) {
            $query->where($column('interest_origin_delegation'), $filters['delegation']);
        }

        if (filled($filters['zone'] ?? null)) {
            $query->where($column('interest_origin_zone'), $filters['zone']);
        }

        if (filled($filters['commercial_user'] ?? null)) {
            $query->where(function ($subQuery) use ($filters, $column): void {
                $subQuery
                    ->where($column('commercial_user_id'), $filters['commercial_user'])
                    ->orWhere($column('commercial_user_name'), $filters['commercial_user']);
            });
        }

        if (filled($filters['lead_type'] ?? null)) {
            $query->where($column('interest_type'), $filters['lead_type']);
        }

        if (filled($filters['search'] ?? null)) {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($subQuery) use ($search, $column): void {
                $subQuery
                    ->where($column('campaign_id'), 'like', $search)
                    ->orWhere($column('campaign_name'), 'like', $search)
                    ->orWhere($column('campaign_acquired'), 'like', $search)
                    ->orWhere($column('source_acquired'), 'like', $search)
                    ->orWhere($column('medium_acquired'), 'like', $search);
            });
        }

        foreach ([
            'has_opportunity' => 'has_opportunity',
            'has_reservation' => 'has_reservation',
            'has_sale' => 'has_sale',
        ] as $filter => $field) {
            $boolean = $this->booleanFilter($filters[$filter] ?? null);

            if ($boolean !== null) {
                $query->where($column($field), $boolean);
            }
        }

        $this->applyBusinessScopeFilter($query, $filters, $alias);
    }

    private function applyLeadAttributionFilters($query, array $filters, ?string $alias = null): void
    {
        $column = fn (string $field): string => $alias ? "{$alias}.{$field}" : $field;

        $query->where($column('interest_is_deleted'), false);

        foreach ([
            'platform',
            'campaign_id',
            'campaign_name',
            'source_acquired',
            'medium_acquired',
            'campaign_acquired',
            'interest_status',
            'vehicle_interest',
        ] as $field) {
            if (filled($filters[$field] ?? null)) {
                $query->where($column($field), $filters[$field]);
            }
        }

        if (filled($filters['delegation'] ?? null)) {
            $query->where($column('interest_origin_delegation'), $filters['delegation']);
        }

        if (filled($filters['zone'] ?? null)) {
            $query->where($column('interest_origin_zone'), $filters['zone']);
        }

        if (filled($filters['commercial_user'] ?? null)) {
            $query->where(function ($subQuery) use ($filters, $column): void {
                $subQuery
                    ->where($column('commercial_user_id'), $filters['commercial_user'])
                    ->orWhere($column('commercial_user_name'), $filters['commercial_user']);
            });
        }

        if (filled($filters['lead_type'] ?? null)) {
            $query->where($column('interest_type'), $filters['lead_type']);
        }

        if (filled($filters['search'] ?? null)) {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($subQuery) use ($search, $column): void {
                $subQuery
                    ->where($column('campaign_id'), 'like', $search)
                    ->orWhere($column('campaign_name'), 'like', $search)
                    ->orWhere($column('source_campaign_name'), 'like', $search);
            });
        }

        foreach ([
            'has_opportunity' => 'has_opportunity',
            'has_reservation' => 'has_reservation',
            'has_sale' => 'has_sale',
            'has_purchase' => 'has_purchase',
        ] as $filter => $field) {
            $boolean = $this->booleanFilter($filters[$filter] ?? null);

            if ($boolean !== null) {
                $query->where($column($field), $boolean);
            }
        }

        $this->applyBusinessScopeFilter($query, $filters, $alias, null, true);
    }

    /** Restrict provider rows by exact platform/account identity. */
    private function applyBusinessScopeFilter($query, array $filters, ?string $primaryAlias = null, ?string $fallbackAlias = null, bool $allowInterestFallback = false): void
    {
        if (! array_key_exists('business_scope', $filters)) {
            return;
        }

        $scope = CampaignBusinessScope::normalize($filters['business_scope'] ?? CampaignBusinessScope::HR_MOTOR);
        $primary = $primaryAlias ? $primaryAlias.'.' : '';
        $accountExpression = $fallbackAlias === null
            ? $primary.'account_id'
            : "COALESCE({$primary}account_id, {$fallbackAlias}.account_id)";
        $outerInterest = $primaryAlias ? $primaryAlias.'.interest_id' : 'campaign_lead_attributions.interest_id';
        $outerPlatform = $primaryAlias ? $primaryAlias.'.platform' : 'campaign_lead_attributions.platform';
        $pairs = CampaignBusinessScope::accountPairs($scope);

        $query->where(function ($scopeQuery) use ($pairs, $primary, $accountExpression, $allowInterestFallback, $fallbackAlias, $outerInterest, $outerPlatform): void {
            foreach ($pairs as $pair) {
                $scopeQuery->orWhere(function ($pairQuery) use ($pair, $primary, $accountExpression): void {
                    $pairQuery->where($primary.'platform', $pair['platform'])
                        ->whereRaw("{$accountExpression} = ?", [$pair['account_id']]);
                });
            }

            if ($allowInterestFallback && $fallbackAlias === null && $pairs !== []) {
                $scopeQuery->orWhereExists(function ($exists) use ($pairs, $outerInterest, $outerPlatform): void {
                    $exists->selectRaw('1')
                        ->from('campaign_attributions as scope_ca')
                        ->whereColumn('scope_ca.interest_id', $outerInterest)
                        ->whereColumn('scope_ca.platform', $outerPlatform)
                        ->where(function ($pairQuery) use ($pairs): void {
                            foreach ($pairs as $pair) {
                                $pairQuery->orWhere(function ($candidate) use ($pair): void {
                                    $candidate->where('scope_ca.platform', $pair['platform'])
                                        ->where('scope_ca.account_id', $pair['account_id']);
                                });
                            }
                        });
                });
            }
        });
    }

    /**
     * Keep the legacy fallback one-to-one. Multiple historical attribution
     * rows for one interest must not multiply dashboard aggregates; an
     * account is exposed only from the latest canonical row for that interest.
     */
    private function canonicalCampaignAttributionSubquery()
    {
        return DB::table('campaign_attributions as canonical')
            ->whereIn('canonical.id', function ($query): void {
                $query->selectRaw('MAX(id)')
                    ->from('campaign_attributions')
                    ->groupBy('interest_id', 'platform');
            });
    }

    private function filterOptions(string $businessScope = CampaignBusinessScope::HR_MOTOR, bool $scopeIsExplicit = false): array
    {
        $scopeFilters = [
            'business_scope' => $businessScope,
            'business_scope_explicit' => $scopeIsExplicit,
        ];
        $metricOptions = DB::table('campaign_platform_daily_metrics');
        $this->applyBusinessScopeFilter($metricOptions, $scopeFilters);

        return [
            'business_scopes' => CampaignBusinessScope::options(),
            'selected_business_scope' => $businessScope,
            'campaign_types' => [
                ['value' => 'all', 'label' => 'Todos'],
                ['value' => 'venta', 'label' => 'Venta'],
                ['value' => 'tasacion', 'label' => 'Tasacion'],
                ['value' => 'exposicion', 'label' => 'Exposicion'],
                ['value' => 'branding', 'label' => 'Branding'],
                ['value' => 'otros', 'label' => 'Otros'],
            ],
            'interest_types' => [
                ['value' => 'venta', 'label' => 'Venta'],
                ['value' => 'venta_con_cambio', 'label' => 'Venta con cambio'],
                ['value' => 'lead', 'label' => 'Lead'],
                ['value' => 'ayvens', 'label' => 'Ayvens'],
                ['value' => 'tasacion', 'label' => 'Tasación'],
            ],
            // Compatibility alias consumed by the current dashboard JavaScript.
            'lead_types' => [
                ['value' => 'venta', 'label' => 'Venta'],
                ['value' => 'venta_con_cambio', 'label' => 'Venta con cambio'],
                ['value' => 'lead', 'label' => 'Lead'],
                ['value' => 'ayvens', 'label' => 'Ayvens'],
                ['value' => 'tasacion', 'label' => 'Tasación'],
            ],
            'platforms' => collect((clone $metricOptions)->distinct()->orderBy('platform')->pluck('platform')->all())
                ->filter(fn (string $platform): bool => in_array($platform, ['google_ads', 'meta'], true))
                ->values()
                ->all(),
            'source_types' => [
                ['value' => 'platform_campaign', 'label' => 'Campana plataforma'],
            ],
            'classifications' => ['Potenciar', 'Revisar', 'Parar', 'Revisar tracking', 'Sin datos suficientes'],
            'campaign_statuses' => [
                ['value' => 'active', 'label' => 'Activas'],
                ['value' => 'inactive', 'label' => 'Inactivas'],
            ],
            'accounts' => $metricOptions
                ->select('account_id', DB::raw('MIN(account_name) as account_name'))
                ->whereNotNull('account_id')
                ->groupBy('account_id')
                ->orderBy('account_id')
                ->get()
                ->map(fn ($row) => ['id' => $row->account_id, 'name' => $row->account_name])
                ->all(),
            'sources' => $this->distinctBusinessField('source_acquired', $businessScope, true),
            'mediums' => $this->distinctBusinessField('medium_acquired', $businessScope, true),
            'campaigns_acquired' => $this->distinctBusinessField('campaign_acquired', $businessScope, true),
            'campaign_ids' => $this->distinctMetricField('campaign_id', $businessScope, true),
            'campaign_names' => $this->distinctMetricField('campaign_name', $businessScope, true),
            'delegations' => $this->distinctBusinessField('interest_origin_delegation', $businessScope, true),
            'zones' => $this->distinctBusinessField('interest_origin_zone', $businessScope, true),
            'interest_statuses' => $this->distinctBusinessField('interest_status', $businessScope, true),
            'lead_statuses' => $this->distinctBusinessField('interest_status', $businessScope, true),
            'commercials' => $this->businessLeadQuery($businessScope, true)
                ->select('commercial_user_id', 'commercial_user_name')
                ->whereNotNull('commercial_user_name')
                ->distinct()
                ->orderBy('commercial_user_name')
                ->get()
                ->map(fn ($row) => ['id' => $row->commercial_user_id ?: $row->commercial_user_name, 'name' => $row->commercial_user_name])
                ->all(),
            'vehicles' => $this->distinctBusinessField('vehicle_interest', $businessScope, true),
            'months' => $this->monthOptions(),
        ];
    }

    private function filterOptionsCached(string $businessScope = CampaignBusinessScope::HR_MOTOR, bool $scopeIsExplicit = false): array
    {
        return Cache::remember(
            'campaign-dashboard-filter-options-v4:'.md5(json_encode([$businessScope, $scopeIsExplicit, $this->filterOptionsVersion()])),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn () => $this->filterOptions($businessScope, $scopeIsExplicit)
        );
    }

    private function businessLeadQuery(string $businessScope, bool $scopeIsExplicit = true)
    {
        $query = DB::table('campaign_lead_attributions');
        $this->applyBusinessScopeFilter($query, [
            'business_scope' => $businessScope,
            'business_scope_explicit' => $scopeIsExplicit,
        ], 'campaign_lead_attributions', null, true);

        return $query;
    }

    /** @return array<int, string> */
    private function distinctBusinessField(string $field, string $businessScope, bool $scopeIsExplicit): array
    {
        return $this->businessLeadQuery($businessScope, $scopeIsExplicit)
            ->whereNotNull($field)
            ->where($field, '<>', '')
            ->distinct()
            ->orderBy($field)
            ->pluck($field)
            ->map(static fn ($value): string => (string) $value)
            ->all();
    }

    private function normalizeContext(mixed $context): string
    {
        $context = $this->normalizer->key($context);

        return in_array($context, ['venta', 'ventas', 'tasacion', 'exposicion', 'branding', 'otros', 'all', 'todas'], true)
            ? ($context === 'todas' ? 'all' : $context)
            : 'all';
    }

    private function normalizeLeadTypeFilter(mixed $leadType): string
    {
        if (blank($leadType) || $this->normalizer->key($leadType) === 'all') {
            return '';
        }

        return $this->leadRecordTypeNormalizer->normalize($leadType) ?? '';
    }

    private function applyCampaignContextFilter($query, array $filters, ?string $alias = null): void
    {
        $context = $this->normalizeContext($filters['context'] ?? 'all');
        $column = $alias ? "{$alias}.campaign_type" : 'campaign_type';

        if ($context === 'all') {
            return;
        }

        if ($context === 'venta') {
            $query->whereIn($column, ['venta', 'exposicion', 'branding', 'otros']);

            return;
        }

        $query->where($column, $context === 'ventas' ? 'venta' : $context);
    }

    private function contextLabel(?string $context): string
    {
        return match ($this->normalizeContext($context)) {
            'venta' => 'Venta',
            'ventas' => 'Ventas',
            'tasacion' => 'Tasacion',
            'exposicion' => 'Exposicion',
            'branding' => 'Branding',
            'otros' => 'Otros',
            default => 'Todos',
        };
    }

    private function contextForRows(array $rows): string
    {
        $types = collect($rows)
            ->map(fn (array $row) => $this->campaignType($row))
            ->filter()
            ->unique()
            ->values();

        return $types->count() === 1 ? (string) $types->first() : 'all';
    }

    private function resultLabelForContext(?string $context): string
    {
        return match ($this->normalizeContext($context)) {
            'venta' => 'Ventas',
            'ventas' => 'Ventas',
            'tasacion' => 'Compras',
            'exposicion' => 'Oportunidades',
            'branding' => 'Intereses',
            'otros' => 'Resultados',
            default => 'Resultados',
        };
    }

    private function resultCountForRow(array $row): int
    {
        return match ($this->campaignType($row)) {
            'venta' => (int) ($row['sales'] ?? 0),
            'tasacion' => (int) ($row['purchases'] ?? 0),
            'exposicion' => (int) ($row['opportunities'] ?? 0),
            'branding' => (int) ($row['leads_salesforce'] ?? 0),
            'otros' => max((int) ($row['sales'] ?? 0), (int) ($row['purchases'] ?? 0), (int) ($row['opportunities'] ?? 0), (int) ($row['leads_salesforce'] ?? 0)),
            default => (int) ($row['sales'] ?? 0) + (int) ($row['purchases'] ?? 0),
        };
    }

    private function resultCountForRows(array $rows): int
    {
        return array_sum(array_map(fn (array $row) => $this->resultCountForRow($row), $rows));
    }

    private function resultCountForTotals(array $totals, ?string $context): int
    {
        return match ($this->normalizeContext($context)) {
            'venta' => (int) ($totals['sales'] ?? 0),
            'ventas' => (int) ($totals['sales'] ?? 0),
            'tasacion' => (int) ($totals['purchases'] ?? 0),
            'exposicion' => (int) ($totals['opportunities'] ?? 0),
            'branding' => (int) ($totals['leads_salesforce'] ?? 0),
            'otros' => max(
                (int) ($totals['sales'] ?? 0),
                (int) ($totals['purchases'] ?? 0),
                (int) ($totals['opportunities'] ?? 0),
                (int) ($totals['leads_salesforce'] ?? 0),
            ),
            default => (int) ($totals['sales'] ?? 0) + (int) ($totals['purchases'] ?? 0),
        };
    }

    private function costPerResultForRow(array $row): ?float
    {
        $resultCount = $this->resultCountForRow($row);

        if ($resultCount <= 0) {
            return null;
        }

        return $this->divide((float) ($row['spend'] ?? 0), $resultCount);
    }

    private function monthOptions(): array
    {
        $cursor = CarbonImmutable::now()->startOfMonth();
        $months = [];

        for ($index = 0; $index < 12; $index++) {
            $month = $cursor->subMonthsNoOverflow($index);
            $months[] = [
                'value' => $month->format('Y-m'),
                'label' => ucfirst($month->locale('es')->translatedFormat('F Y')),
                'start' => $month->startOfMonth()->toDateString(),
                'end' => $month->endOfMonth()->toDateString(),
            ];
        }

        return $months;
    }

    private function distinct(string $table, string $column): array
    {
        return DB::table($table)
            ->whereNotNull($column)
            ->where($column, '<>', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();
    }

    private function distinctAdvertisingCampaignField(string $column): array
    {
        return DB::table('campaign_platform_daily_metrics')
            ->whereIn('platform', ['meta', 'google_ads'])
            ->whereNotNull($column)
            ->where($column, '<>', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();
    }

    private function distinctFromBoth(string $column): array
    {
        return collect($this->distinct('campaign_attributions', $column))
            ->merge($this->distinct('campaign_lead_attributions', $column))
            ->merge($this->distinct('campaign_platform_daily_metrics', $column))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    private function period(array $filters): array
    {
        $end = $this->parseDate($filters['end_date'], CarbonImmutable::now(self::REPORT_TIMEZONE)->subDay())->endOfDay();
        $start = $this->parseDate($filters['start_date'], $end->subDays(30))->startOfDay();

        if ($start->greaterThan($end)) {
            $start = $end->subDays(30)->startOfDay();
        }

        return [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'start_at' => $start->utc(),
            'end_at' => $end->addDay()->startOfDay()->utc(),
            'start_local' => $start,
            'end_local' => $end,
        ];
    }

    /**
     * @return array<int, string>|string
     */
    private function campaignNameFilter(mixed $value): array|string
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map(
                fn ($item) => trim((string) $item),
                $value
            ), fn (string $item): bool => $item !== ''));
        }

        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        $parts = array_values(array_filter(array_map('trim', preg_split('/[|,]/', $value) ?: [])));

        return count($parts) > 1 ? $parts : $value;
    }

    private function rowKey(array $row, bool $includeAccount = false): string
    {
        $sourceType = $row['campaign_source_type'] ?? '';
        $platform = $row['platform'] ?? 'unknown';
        $campaignId = $row['campaign_id'] ?? '';
        $campaignNameKey = $this->normalizer->key($row['campaign_name'] ?? '');

        $accountId = $includeAccount ? ($row['account_id'] ?? '') : '';

        if ($sourceType === 'platform_campaign' && filled($campaignId)) {
            return implode('|', [
                $sourceType,
                $platform,
                $accountId,
                $campaignId,
                $campaignNameKey,
            ]);
        }

        return implode('|', [
            $sourceType,
            $platform,
            $accountId,
            $campaignId,
            $campaignNameKey,
        ]);
    }

    private function hasAttributionSpecificFilters(array $filters): bool
    {
        foreach ([
            'source_acquired',
            'medium_acquired',
            'campaign_acquired',
            'campaign_source_type',
            'delegation',
            'zone',
            'interest_status',
            'has_opportunity',
            'has_reservation',
            'has_sale',
            'commercial_user',
            'vehicle_interest',
            'lead_type',
        ] as $key) {
            if ($key === 'campaign_source_type' && ($filters[$key] ?? null) === 'platform_campaign') {
                continue;
            }

            if (filled($filters[$key] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function booleanFilter(?string $value): ?bool
    {
        if (! filled($value) || $value === 'all') {
            return null;
        }

        return in_array($value, ['1', 'true', 'yes', 'si', 's'], true)
            ? true
            : (in_array($value, ['0', 'false', 'no', 'n'], true) ? false : null);
    }

    private function divide(float|int|null $numerator, float|int|null $denominator): ?float
    {
        if ($denominator === null || (float) $denominator === 0.0) {
            return null;
        }

        return round(((float) $numerator) / ((float) $denominator), 4);
    }

    private function parseDate(?string $value, CarbonImmutable $fallback): CarbonImmutable
    {
        if (blank($value)) {
            return $fallback;
        }

        try {
            return CarbonImmutable::parse($value, self::REPORT_TIMEZONE)->setTimezone(self::REPORT_TIMEZONE);
        } catch (Throwable) {
            return $fallback;
        }
    }

    private function reportDateTime(mixed $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        return CarbonImmutable::parse($value)->setTimezone(self::REPORT_TIMEZONE);
    }

    private function lastUpdated(): ?CarbonImmutable
    {
        $updated = max(
            DB::table('campaign_lead_attributions')->max('updated_at') ?: '',
            CampaignPlatformDailyMetric::query()->max('updated_at') ?: ''
        );

        return $updated ? CarbonImmutable::parse($updated) : null;
    }

    private function lastMetricSyncedAt(): ?CarbonImmutable
    {
        $syncedAt = CampaignPlatformDailyMetric::query()->max('synced_at');

        return $syncedAt ? CarbonImmutable::parse($syncedAt) : null;
    }

    private function campaignDatasetMetadata(array $period, array $filters): array
    {
        $interestRun = app(InterestGenerationReader::class)->f2();
        $interestSync = $interestRun?->status === 'completed' ? $interestRun->source_cutoff_at : null;
        $metaSync = CampaignPlatformDailyMetric::query()->where('platform', 'meta')->max('synced_at');
        $googleSync = CampaignPlatformDailyMetric::query()->where('platform', 'google_ads')->max('synced_at');
        $attributionBuild = DB::table('campaign_lead_attributions')->max('updated_at');
        $publication = app(CampaignPublicationReadiness::class)->published($period['start_at'], $period['end_at'], $filters);
        $cutoff = $publication['cutoff'];

        return [
            'salesforce_interests_synced_at' => $this->reportDateTime($interestSync)?->toIso8601String(),
            'salesforce_leads_synced_at' => $this->reportDateTime($interestSync)?->toIso8601String(),
            'meta_synced_at' => $this->reportDateTime($metaSync)?->toDateTimeString(),
            'google_synced_at' => $this->reportDateTime($googleSync)?->toDateTimeString(),
            'attribution_built_at' => $this->reportDateTime($attributionBuild)?->toDateTimeString(),
            'dataset_generated_at' => CarbonImmutable::now(self::REPORT_TIMEZONE)->toDateTimeString(),
            'dataset_cutoff_at' => $cutoff?->setTimezone(self::REPORT_TIMEZONE)->toDateTimeString(),
            'dataset_freshness_reason' => $publication['reason'],
        ];
    }

    private function dataVersion(): array
    {
        $interestRun = app(InterestGenerationReader::class)->f2();

        return [
            'business_scope_registry' => config('campaigns.business_scopes'),
            'attributions_updated_at' => DB::table('campaign_lead_attributions')->max('updated_at'),
            'metrics_updated_at' => CampaignPlatformDailyMetric::query()->max('updated_at'),
            'opportunity_interest_context' => $this->opportunityInterestAttribution->capture(),
            'dashboard_cache_version' => Cache::get('campaign_dashboard_cache_version', 1),
            'interest_sync_run' => $interestRun?->toArray(),
            'campaign_sync_operations_updated_at' => DB::table('operational_task_states')
                ->whereIn('task_key', ['campaigns-sync-meta', 'campaigns-sync-google'])->max('updated_at'),
            'campaign_pipeline_latest_run' => DB::table('report_sync_runs')
                ->whereIn('dataset', ['campaign_platform_daily_metrics', 'salesforce_interests', 'salesforce_opportunities',
                    CampaignPublicationReadiness::ATTRIBUTION_DATASET, CampaignPublicationReadiness::PUBLICATION_DATASET])
                ->orderByDesc('id')->first(['id', 'status', 'updated_at']),
        ];
    }

    private function filterOptionsVersion(): array
    {
        return [
            'business_scope_registry' => config('campaigns.business_scopes'),
            'interest_generation' => app(InterestGenerationReader::class)->generation()->id,
            'campaign_lead_attributions_updated_at' => DB::table('campaign_lead_attributions')->max('updated_at'),
            'campaign_attributions_updated_at' => DB::table('campaign_attributions')->max('updated_at'),
            'metrics_updated_at' => CampaignPlatformDailyMetric::query()->max('updated_at'),
            'dashboard_cache_version' => Cache::get('campaign_dashboard_cache_version', 1),
        ];
    }
}
