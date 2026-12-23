<?php

namespace App\Services\Campaigns;

use App\Models\ReportSyncRun;
use App\Models\SalesforceOpportunity;
use App\Models\SalesforceOpportunityInterestDirectRun;
use App\Services\Reports\Leads\OperationalInterestSourceReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Computes relationship evidence from the pinned Interest month and the current
 * local Opportunity materialization. It deliberately excludes global run IDs
 * from the fingerprint so another period can be synchronized without changing
 * an unchanged historical month.
 */
final class CampaignOperationalRelationshipEvidence
{
    private const BATCH = 500;

    public function __construct(
        private readonly OperationalInterestSourceReader $interests,
        private readonly CampaignAttributionBuilderService $matching,
        private readonly CampaignSaleAmountResolver $amounts,
    ) {}

    /** @return array<string,mixed> */
    public function current(array $source, string $endDate): array
    {
        $opportunities = ReportSyncRun::query()->useWritePdo()
            ->where('dataset', 'salesforce_opportunities')->where('source', 'salesforce')
            ->orderByDesc('id')->first();
        $direct = SalesforceOpportunityInterestDirectRun::query()->useWritePdo()->orderByDesc('id')->first();
        $referenceFingerprint = $direct?->stats['reference_fingerprint'] ?? null;
        $available = $opportunities?->status === 'completed' && $opportunities->completed_at !== null
            && $opportunities->source_cutoff_at !== null && $direct?->status === 'completed'
            && $direct->completed_at !== null && $direct->source_cutoff_at !== null
            && is_string($referenceFingerprint) && preg_match('/^[a-f0-9]{64}$/', $referenceFingerprint) === 1
            && $direct->completed_at->greaterThanOrEqualTo($opportunities->completed_at)
            && $direct->source_cutoff_at->greaterThanOrEqualTo($opportunities->source_cutoff_at)
            && $opportunities->source_cutoff_at->greaterThanOrEqualTo(CarbonImmutable::parse($source['observed_at'], 'UTC'))
            && $direct->source_cutoff_at->greaterThanOrEqualTo(CarbonImmutable::parse($source['observed_at'], 'UTC'));

        $base = [
            'available' => $available,
            'opportunity_run_id' => $opportunities?->id,
            'opportunity_cutoff_at' => $opportunities?->source_cutoff_at?->toDateTimeString(),
            'direct_run_id' => $direct?->id,
            'direct_cutoff_at' => $direct?->source_cutoff_at?->toDateTimeString(),
        ];

        if (! $available) {
            return $base + [
                'fingerprint' => hash('sha256', json_encode([
                    'available' => false,
                    'opportunity_status' => $opportunities?->status,
                    'opportunity_cutoff_at' => $opportunities?->source_cutoff_at?->toIso8601String(),
                    'direct_status' => $direct?->status,
                    'direct_cutoff_at' => $direct?->source_cutoff_at?->toIso8601String(),
                ], JSON_THROW_ON_ERROR)),
            ];
        }

        $hash = hash_init('sha256');
        $processed = 0;
        $this->walk($source, $endDate, (int) $direct->id, function (array $event) use (&$hash, &$processed): void {
            hash_update($hash, json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n");
            $processed++;
        });

        return $base + ['available' => true, 'fingerprint' => hash_final($hash), 'processed' => $processed];
    }

    /** Existing runs have the old global fingerprint. Promote only after a row-level comparison. */
    public function matchesMaterializedAttributions(int $runId, array $source, string $endDate): bool
    {
        $expected = DB::table('campaign_operational_attributions')->where('run_id', $runId)
            ->get([
                'interest_key', 'opportunity_key', 'campaign_type', 'opportunity_relationship_status',
                'has_opportunity', 'has_reservation', 'has_fallen_reservation', 'has_sale', 'has_purchase', 'sale_amount',
            ])->keyBy('interest_key');
        if ($expected->isEmpty()) {
            return false;
        }

        $directRunId = (int) (SalesforceOpportunityInterestDirectRun::query()->useWritePdo()->orderByDesc('id')->value('id') ?? 0);
        if ($directRunId < 1) {
            return false;
        }

        $matched = 0;
        $valid = true;
        $this->walk($source, $endDate, $directRunId, function (array $event) use (&$expected, &$matched, &$valid): void {
            $row = $expected->get($event['interest_key']);
            if ($row === null) {
                return;
            }
            $matched++;
            $flags = $event['flags'];
            if ($row->campaign_type === 'tasacion') {
                $flags['has_sale'] = false;
                $flags['sale_amount'] = null;
            }
            if ($row->campaign_type === 'venta') {
                $flags['has_purchase'] = false;
            }
            $valid = $valid && $row->opportunity_key === $event['opportunity_key']
                && $row->opportunity_relationship_status === $event['relationship_status']
                && (bool) $row->has_opportunity === (bool) $flags['has_opportunity']
                && (bool) $row->has_reservation === (bool) $flags['has_reservation']
                && (bool) $row->has_fallen_reservation === (bool) $flags['has_fallen_reservation']
                && (bool) $row->has_sale === (bool) $flags['has_sale']
                && (bool) $row->has_purchase === (bool) $flags['has_purchase']
                && $this->amountEquals($row->sale_amount, $flags['sale_amount']);
        });

        return $valid && $matched === $expected->count();
    }

    /** @param callable(array<string,mixed>):void $consume */
    private function walk(array $source, string $endDate, int $directRunId, callable $consume): void
    {
        $this->interests->eachBatch($source, function (array $batch) use ($endDate, $directRunId, $source, $consume): void {
            $batch = array_values(array_filter($batch, static fn (array $interest): bool => CarbonImmutable::parse($interest['functional_created_at'], 'UTC')
                ->setTimezone('Europe/Madrid')->toDateString() <= $endDate));
            if ($batch === []) {
                return;
            }

            $interestIds = array_column($batch, 'salesforce_id');
            $inverseIds = array_values(array_unique(array_filter(array_column($batch, 'inverse_opportunity_salesforce_id'))));
            $directs = DB::table('salesforce_opportunity_interest_directs')->where('direct_run_id', $directRunId)
                ->whereIn('interest_salesforce_id', $interestIds)
                ->get(['opportunity_salesforce_id', 'interest_salesforce_id', 'reference_status', 'opportunity_is_deleted'])
                ->groupBy('interest_salesforce_id');
            $inverseCounts = $inverseIds === [] ? collect() : DB::table('salesforce_interest_operational_rows')
                ->where('run_id', $source['run_id'])->where('is_deleted', false)->whereIn('inverse_opportunity_salesforce_id', $inverseIds)
                ->groupBy('inverse_opportunity_salesforce_id')
                ->select('inverse_opportunity_salesforce_id', DB::raw('COUNT(*) as total'))
                ->pluck('total', 'inverse_opportunity_salesforce_id');
            $columns = array_values(array_unique(array_merge([
                'salesforce_id', 'stage_name', 'record_type_name', 'reservation', 'reservation_date', 'cv_signed', 'cv_signed_date',
                'is_deleted', 'deletion_detection_source',
            ], $this->amounts->opportunitySelectColumns())));
            $opportunities = $inverseIds === [] ? collect() : DB::table('salesforce_opportunities')
                ->whereIn('salesforce_id', $inverseIds)->get($columns)->keyBy('salesforce_id');

            foreach ($batch as $interest) {
                $inverseId = $interest['inverse_opportunity_salesforce_id'];
                $references = $directs->get($interest['salesforce_id'], collect());
                $direct = $references->first();
                $opportunity = $opportunities->get($inverseId);
                $resolved = $inverseId !== null && $references->count() === 1
                    && (int) $inverseCounts->get($inverseId, 0) === 1
                    && $direct?->opportunity_salesforce_id === $inverseId
                    && $direct?->reference_status === 'valid' && ! $direct?->opportunity_is_deleted
                    && $opportunity !== null
                    && ! ($opportunity->is_deleted && $opportunity->deletion_detection_source === SalesforceOpportunity::DELETION_SOURCE_QUERY_ALL);
                $flags = $this->matching->operationalOpportunityFlags((object) [], $resolved ? $opportunity : null);
                $consume([
                    'interest_key' => $this->key($interest['salesforce_id']),
                    'content_hash' => $interest['content_hash'],
                    'interest_type' => $interest['type'],
                    'inverse_opportunity_key' => $inverseId === null ? null : $this->key($inverseId),
                    'inverse_count' => (int) $inverseCounts->get($inverseId, 0),
                    'references' => $references->map(fn (object $reference): array => [
                        'opportunity_key' => $this->key($reference->opportunity_salesforce_id),
                        'status' => $reference->reference_status,
                        'deleted' => (bool) $reference->opportunity_is_deleted,
                    ])->sortBy(fn (array $reference): string => json_encode($reference))->values()->all(),
                    'opportunity' => $opportunity === null ? null : $this->opportunitySignature($opportunity, $columns),
                    'relationship_status' => $resolved ? 'both_match' : 'unresolved',
                    'opportunity_key' => $resolved ? $this->key($opportunity->salesforce_id) : null,
                    'flags' => $flags,
                ]);
            }
        });
    }

    /** @param list<string> $columns */
    private function opportunitySignature(object $opportunity, array $columns): array
    {
        $signature = [];
        foreach ($columns as $column) {
            $value = $opportunity->{$column} ?? null;
            $signature[$column] = $column === 'raw_payload' && $value !== null
                ? hash('sha256', (string) $value) : $value;
        }

        return $signature;
    }

    private function amountEquals(mixed $left, mixed $right): bool
    {
        if ($left === null || $right === null) {
            return $left === null && $right === null;
        }

        return number_format((float) $left, 2, '.', '') === number_format((float) $right, 2, '.', '');
    }

    private function key(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
