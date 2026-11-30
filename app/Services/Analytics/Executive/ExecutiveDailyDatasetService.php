<?php

namespace App\Services\Analytics\Executive;

use App\Services\Reports\Leads\InterestDatasetUnavailable;
use App\Services\Reports\Leads\OperationalInterestMonthlyReader;
use App\Services\Reports\Leads\ProvisionalInterestSourceUnavailable;
use App\Services\Reports\Leads\SalesforceInterestDashboardDatasetService;
use App\Services\Reports\ReservationsSales\ReservationsSalesDashboardDatasetService;
use Carbon\CarbonImmutable;
use RuntimeException;

final class ExecutiveDailyDatasetService
{
    public const TIMEZONE = 'Europe/Madrid';

    private const ATTRIBUTION_ONLY_FIELDS = [
        'owner_id',
        'owner_name',
        'commercial_delegation',
        'delivery_store',
        'zone',
        'portal',
    ];

    private const REFERENCE_OFFSETS = [
        'd7' => 7,
        'd14' => 14,
        'd21' => 21,
        'd28' => 28,
        'd364' => 364,
    ];

    public function __construct(
        private readonly SalesforceInterestDashboardDatasetService $leads,
        private readonly ReservationsSalesDashboardDatasetService $reservationsSales,
        private readonly OperationalInterestMonthlyReader $operationalInterests,
    ) {}

    /** @return array<string, mixed> */
    public function build(?CarbonImmutable $now = null): array
    {
        $execution = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $cutoffDate = $execution->subDay()->toDateString();
        $cutoffStart = CarbonImmutable::parse($cutoffDate, self::TIMEZONE)->startOfDay();
        $cutoffEndExclusive = $cutoffStart->addDay();
        $mtdStart = $cutoffStart->startOfMonth();

        $metrics = [
            'leads' => $this->metric('leads', $cutoffStart, $cutoffEndExclusive, $mtdStart),
            'reservas' => $this->metric('reservas', $cutoffStart, $cutoffEndExclusive, $mtdStart),
            'ventas' => $this->metric('ventas', $cutoffStart, $cutoffEndExclusive, $mtdStart),
        ];

        return [
            'cutoff' => [
                'date' => $cutoffDate,
                'timezone' => self::TIMEZONE,
                'day_complete' => collect($metrics)->every(fn (array $metric): bool => $metric['day_complete'] === true),
                'start_inclusive' => $cutoffStart->toIso8601String(),
                'end_exclusive' => $cutoffEndExclusive->toIso8601String(),
            ],
            'mtd_period' => [
                'start_inclusive' => $mtdStart->toIso8601String(),
                'end_exclusive' => $cutoffEndExclusive->toIso8601String(),
                'timezone' => self::TIMEZONE,
            ],
            'metrics' => $metrics,
        ];
    }

    /** @return array<string, mixed> */
    private function metric(
        string $metric,
        CarbonImmutable $cutoffStart,
        CarbonImmutable $cutoffEndExclusive,
        CarbonImmutable $mtdStart,
    ): array {
        $current = $this->sample($metric, $cutoffStart, $cutoffEndExclusive);
        $references = [];
        foreach (self::REFERENCE_OFFSETS as $key => $offset) {
            $referenceStart = $cutoffStart->subDays($offset);
            $references[$key] = $this->sample($metric, $referenceStart, $referenceStart->addDay());
        }
        $mtd = $this->sample($metric, $mtdStart, $cutoffEndExclusive);
        $weeklyReferences = [
            'd7' => $references['d7']['value'],
            'd14' => $references['d14']['value'],
            'd21' => $references['d21']['value'],
            'd28' => $references['d28']['value'],
            'd364' => $references['d364']['value'],
        ];
        $requiredSamples = [
            $current,
            $references['d7'],
            $references['d14'],
            $references['d21'],
            $references['d28'],
        ];
        $dataIncident = collect($requiredSamples)->contains(fn (array $sample): bool => $sample['data_incident']);
        $dayComplete = ! $dataIncident
            && collect($requiredSamples)->every(fn (array $sample): bool => $sample['complete']);
        $health = $this->health($requiredSamples, $dataIncident);

        return [
            'metric_key' => $metric,
            'current' => $current['value'],
            'references' => $weeklyReferences,
            'mtd' => $mtd['value'],
            'data_health' => $health,
            'day_complete' => $dayComplete,
            'data_incident' => $dataIncident,
            'provisional' => collect([$current, $mtd])->contains(fn (array $sample): bool => $sample['provisional']),
            'coverage' => [
                'current' => $this->coveragePayload($current),
                'references' => collect($references)->map(fn (array $sample): array => $this->coveragePayload($sample))->all(),
                'mtd' => $this->coveragePayload($mtd),
            ],
            'source_cutoff' => $current['source_cutoff'],
            'engine_input' => [
                'metric_key' => $metric,
                'current' => $current['value'],
                'references' => $weeklyReferences,
                'config' => ExecutiveMetricRulesEngine::defaultMetricConfigs()[$metric],
                'data_health' => $health,
                'day_complete' => $dayComplete,
                'data_incident' => $dataIncident,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function sample(string $metric, CarbonImmutable $start, CarbonImmutable $endExclusive): array
    {
        $raw = $metric === 'leads'
            ? $this->leadSample($start, $endExclusive)
            : $this->reservationSalesSample($metric, $start, $endExclusive);
        $sourceCutoff = $this->sourceCutoff($raw['source_cutoff']);
        $baseCovered = $this->baseCoverageCovered($raw['source_cutoff']);
        $provisional = (bool) ($raw['provisional'] ?? false);
        $complete = $baseCovered === null || $provisional
            ? $sourceCutoff !== null && $sourceCutoff->greaterThanOrEqualTo($endExclusive)
            : $baseCovered && $sourceCutoff !== null && $sourceCutoff->greaterThanOrEqualTo($endExclusive);
        $incident = (bool) ($raw['data_incident'] ?? false)
            || $this->syncRunIncident($raw['source_cutoff']);
        $rawValue = ($raw['value_available'] ?? true) && $raw['value'] !== null
            ? (int) $raw['value']
            : null;

        return [
            'date' => $start->toDateString(),
            'start_inclusive' => $start->toIso8601String(),
            'end_exclusive' => $endExclusive->toIso8601String(),
            'value' => $complete && ! $incident && $raw['value'] !== null ? (int) $raw['value'] : null,
            'raw_value' => $rawValue,
            'complete' => $complete,
            'provisional' => $provisional,
            'data_incident' => $incident,
            'source_cutoff' => $raw['source_cutoff'],
            'coverage' => $raw['coverage'],
        ];
    }

    /** @return array<string, mixed> */
    private function leadSample(CarbonImmutable $start, CarbonImmutable $endExclusive): array
    {
        $endInclusive = $endExclusive->subSecond();
        try {
            $sample = $this->leads->executiveLeadTotal($start, $endInclusive);
        } catch (InterestDatasetUnavailable) {
            try {
                return $this->operationalInterests->executiveDailyTotal($start, $endExclusive);
            } catch (ProvisionalInterestSourceUnavailable) {
                return [
                    'value' => null,
                    'value_available' => false,
                    'source_cutoff' => [
                        'dataset_cutoff_at' => null,
                        'sync_run_status' => 'missing_or_unaligned',
                    ],
                    'coverage' => [],
                    'data_incident' => true,
                ];
            }
        } catch (RuntimeException) {
            return [
                'value' => null,
                'value_available' => false,
                'source_cutoff' => [
                    'dataset_cutoff_at' => null,
                    'sync_run_status' => 'missing_or_unaligned',
                ],
                'coverage' => [],
                'data_incident' => true,
            ];
        }

        return [
            'value' => $sample['value'],
            'source_cutoff' => $sample['source_cutoff'],
            'coverage' => $sample['coverage'],
            'provisional' => (bool) ($sample['provisional'] ?? false),
            'data_incident' => false,
            'value_available' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function reservationSalesSample(string $metric, CarbonImmutable $start, CarbonImmutable $endExclusive): array
    {
        $sample = $this->reservationsSales->executiveProduction($start, $endExclusive);
        $qualityIncidents = collect($sample['data_quality']['incidents'] ?? [])
            ->where('breakdown_status', 'data_quality_incident')
            ->values();
        $globalIncidents = $qualityIncidents->filter(function (mixed $incident): bool {
            if (! is_array($incident)) {
                return true;
            }

            $fields = collect($incident['conflicting_fields'] ?? [])
                ->filter(fn (mixed $field): bool => is_string($field))
                ->values()->all();

            return $fields === [] || array_diff($fields, self::ATTRIBUTION_ONLY_FIELDS) !== [];
        })->values();
        $attributionIncidents = $qualityIncidents->count() - $globalIncidents->count();

        return [
            'value' => $sample[$metric],
            'value_available' => filled($sample['source_cutoff']['dataset_cutoff_at'] ?? null),
            'source_cutoff' => $sample['source_cutoff'],
            'coverage' => [
                'duplicate_event_groups' => $sample['data_quality']['duplicate_event_groups'] ?? 0,
                'incident_count' => $qualityIncidents->count(),
                'attribution_incident_count' => $attributionIncidents,
                'global_incident_count' => $globalIncidents->count(),
            ],
            'data_incident' => $globalIncidents->isNotEmpty(),
        ];
    }

    private function sourceCutoff(array $sourceCutoff): ?CarbonImmutable
    {
        $value = $sourceCutoff['dataset_cutoff_at'] ?? null;
        if (blank($value)) {
            return null;
        }

        return CarbonImmutable::parse((string) $value, self::TIMEZONE)->setTimezone(self::TIMEZONE);
    }

    /** @param  array<int, array<string, mixed>>  $requiredSamples */
    private function health(array $requiredSamples, bool $dataIncident): string
    {
        if ($dataIncident) {
            return ExecutiveMetricRulesEngine::HEALTH_INCIDENT;
        }

        if (collect($requiredSamples)->contains(fn (array $sample): bool => $sample['provisional'])) {
            return ExecutiveMetricRulesEngine::HEALTH_PARTIAL;
        }

        if (collect($requiredSamples)->contains(fn (array $sample): bool => $this->missingCoverage($sample['source_cutoff']))) {
            return ExecutiveMetricRulesEngine::HEALTH_PARTIAL;
        }

        if (collect($requiredSamples)->contains(fn (array $sample): bool => ! $sample['complete'])) {
            return ExecutiveMetricRulesEngine::HEALTH_STALE;
        }

        return ExecutiveMetricRulesEngine::HEALTH_UPDATED;
    }

    private function syncRunIncident(array $sourceCutoff): bool
    {
        $status = $sourceCutoff['freshness_status'] ?? $sourceCutoff['sync_run_status'] ?? null;

        return filled($status) && $status !== 'completed';
    }

    private function baseCoverageCovered(array $sourceCutoff): ?bool
    {
        $status = $sourceCutoff['coverage_base_status'] ?? null;

        return $status === null ? null : $status === 'covered';
    }

    private function missingCoverage(array $sourceCutoff): bool
    {
        $baseCovered = $this->baseCoverageCovered($sourceCutoff);

        if ($baseCovered !== null) {
            return ! $baseCovered;
        }

        return $this->sourceCutoff($sourceCutoff) === null;
    }

    /** @return array<string, mixed> */
    private function coveragePayload(array $sample): array
    {
        return [
            'date' => $sample['date'],
            'start_inclusive' => $sample['start_inclusive'],
            'end_exclusive' => $sample['end_exclusive'],
            'complete' => $sample['complete'],
            'data_incident' => $sample['data_incident'],
            'provisional' => $sample['provisional'],
            'raw_value' => $sample['raw_value'],
            'details' => $sample['coverage'],
            'source_cutoff' => $sample['source_cutoff'],
        ];
    }
}
