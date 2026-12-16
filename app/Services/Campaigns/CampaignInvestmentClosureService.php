<?php

namespace App\Services\Campaigns;

use App\Models\ReportUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CampaignInvestmentClosureService
{
    public const RULE_VERSION = '2026-08-07.1';

    public const REVIEW_RULE_VERSION = '2026-12-16.1';

    public function __construct(private readonly CampaignOpenInvestmentWindow $openWindow) {}

    public function status(string $month): array
    {
        $monthKey = $this->month($month)->toDateString();
        $closure = DB::table('campaign_investment_closures')->where('month', $monthKey)->first();

        return [
            'month' => $monthKey,
            'investment_status' => $closure?->status === 'closed' ? 'closed' : 'open',
            'commercial_results_status' => 'open',
            'snapshot_version' => (int) ($closure?->snapshot_version ?? 0),
            'closed_at' => $closure?->closed_at,
            'reopened_at' => $closure?->reopened_at,
            'economic_review' => $this->latestReview($closure?->id),
        ];
    }

    /**
     * Stage an additive economic correction without changing the certified snapshot.
     * Only an explicitly approved review is used by dashboard reads.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function prepareReview(
        string $month,
        array $rows,
        ReportUser $user,
        string $reason,
        string $sourceCutoffAt,
        int $baseVersion = 0,
        string $sourceType = 'provider',
        array $sourceRunIds = [],
        ?string $authorizationReference = null,
    ): array {
        if (mb_strlen(trim($reason)) < 10) {
            throw new \InvalidArgumentException('El motivo de la revisión económica debe tener al menos 10 caracteres.');
        }
        if ($rows === []) {
            throw new \InvalidArgumentException('La revisión económica debe contener al menos una fila.');
        }

        return $this->openWindow->synchronized(fn (): array => DB::transaction(function () use ($month, $rows, $user, $reason, $sourceCutoffAt, $baseVersion, $sourceType, $sourceRunIds, $authorizationReference): array {
            $monthDate = $this->month($month);
            $sourceCutoff = CarbonImmutable::parse($sourceCutoffAt);
            $closure = DB::table('campaign_investment_closures')->where('month', $monthDate->toDateString())->lockForUpdate()->first();
            if ($closure?->status !== 'closed') {
                throw new \LogicException('Solo se pueden revisar meses económicos cerrados.');
            }

            $latestApprovedVersion = (int) DB::table('campaign_investment_closure_reviews')
                ->where('closure_id', $closure->id)->where('status', 'approved')->max('version');
            if ($baseVersion !== $latestApprovedVersion) {
                throw new \LogicException('La revisión parte de una versión económica obsoleta; vuelva a cargar el cierre antes de preparar otra.');
            }
            if (DB::table('campaign_investment_closure_reviews')
                ->where('closure_id', $closure->id)->where('status', 'prepared')->exists()) {
                throw new \LogicException('Ya existe una revisión económica preparada para este cierre.');
            }

            $snapshot = DB::table('campaign_investment_closure_snapshots')
                ->where('closure_id', $closure->id)->where('version', $closure->snapshot_version)->first('economic_rows');
            $snapshotRows = json_decode((string) ($snapshot?->economic_rows ?? ''), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($snapshotRows) || $snapshotRows === []) {
                throw new \LogicException('El snapshot certificado no permite preparar una revisión.');
            }

            $baseRows = [];
            foreach ($this->effectiveEconomicRows((int) $closure->id, $snapshotRows, (int) $closure->snapshot_version) as $snapshotRow) {
                if (is_array($snapshotRow)) {
                    $baseRows[$this->economicIdentity($snapshotRow)] = $snapshotRow;
                }
            }
            $normalizedRows = [];
            foreach ($rows as $row) {
                $normalized = $this->normalizeReviewRow($row);
                $key = $this->economicIdentity($normalized);
                if (isset($normalizedRows[$key])) {
                    throw new \InvalidArgumentException('La revisión contiene dos filas con la misma identidad económica.');
                }
                $normalizedRows[$key] = $normalized;
            }
            $normalizedRows = $this->validateReviewEvidence(
                $monthDate,
                array_values($normalizedRows),
                $sourceType,
                $sourceRunIds,
                $sourceCutoff,
                $authorizationReference,
            );

            $version = ((int) DB::table('campaign_investment_closure_reviews')
                ->where('closure_id', $closure->id)->max('version')) + 1;
            $now = now();
            $reviewId = DB::table('campaign_investment_closure_reviews')->insertGetId([
                'closure_id' => $closure->id,
                'version' => $version,
                'base_version' => $baseVersion,
                'base_snapshot_version' => (int) $closure->snapshot_version,
                'status' => 'prepared',
                'reason' => trim($reason),
                'source_cutoff_at' => $sourceCutoff->toDateTimeString(),
                'source_type' => $sourceType,
                'source_run_ids' => $sourceRunIds === [] ? null : json_encode(array_values(array_unique(array_map('intval', $sourceRunIds))), JSON_THROW_ON_ERROR),
                'authorization_reference' => $authorizationReference === null ? null : trim($authorizationReference),
                'rule_version' => self::REVIEW_RULE_VERSION,
                'prepared_by' => $user->id,
                'prepared_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($normalizedRows as $row) {
                DB::table('campaign_investment_closure_review_rows')->insert([
                    'review_id' => $reviewId,
                    'platform' => $row['platform'],
                    'account_id' => $row['account_id'],
                    'campaign_id' => $row['campaign_id'],
                    'campaign_name' => $row['campaign_name'],
                    'economic_row' => json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'previous_row' => isset($baseRows[$this->economicIdentity($row)])
                        ? json_encode($baseRows[$this->economicIdentity($row)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            DB::table('campaign_investment_closure_events')->insert([
                'closure_id' => $closure->id,
                'event' => 'economic_review_prepared',
                'from_status' => 'closed',
                'to_status' => 'closed',
                'actor_id' => $user->id,
                'reason' => trim($reason),
                'metadata' => json_encode(['review_id' => $reviewId, 'review_version' => $version], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['review_id' => (int) $reviewId, 'version' => $version, 'base_version' => $baseVersion, 'status' => 'prepared', 'month' => $monthDate->toDateString()];
        }));
    }

    /** Approve a staged review; the original closure snapshot remains untouched. */
    public function approveReview(string $month, int $version, ReportUser $user): array
    {
        if ($version < 1) {
            throw new \InvalidArgumentException('La versión de revisión no es válida.');
        }

        $result = $this->openWindow->synchronized(fn (): array => DB::transaction(function () use ($month, $version, $user): array {
            $closure = DB::table('campaign_investment_closures')->where('month', $this->month($month)->toDateString())->lockForUpdate()->first();
            if ($closure?->status !== 'closed') {
                throw new \LogicException('El mes económico debe permanecer cerrado durante la aprobación.');
            }
            $review = DB::table('campaign_investment_closure_reviews')
                ->where('closure_id', $closure->id)->where('version', $version)->lockForUpdate()->first();
            if ($review === null || $review->status !== 'prepared') {
                throw new \LogicException('La revisión no está preparada para aprobación.');
            }
            if ((int) ($review->base_version ?? -1) !== (int) DB::table('campaign_investment_closure_reviews')
                ->where('closure_id', $closure->id)->where('status', 'approved')->max('version')) {
                throw new \LogicException('La revisión quedó obsoleta porque el cierre tiene otra versión aprobada.');
            }
            if ((int) ($review->base_snapshot_version ?? -1) !== (int) $closure->snapshot_version) {
                throw new \LogicException('La revisión no pertenece al snapshot certificado vigente.');
            }

            $reviewRows = DB::table('campaign_investment_closure_review_rows')->where('review_id', $review->id)->get('economic_row')
                ->map(fn (object $row): array => json_decode((string) $row->economic_row, true, 512, JSON_THROW_ON_ERROR))
                ->all();
            $validatedRows = $this->validateReviewEvidence(
                $this->month($closure->month),
                $reviewRows,
                (string) $review->source_type,
                $this->decodeIds($review->source_run_ids ?? null),
                CarbonImmutable::parse($review->source_cutoff_at),
                $review->authorization_reference,
            );
            foreach ($validatedRows as $row) {
                DB::table('campaign_investment_closure_review_rows')
                    ->where('review_id', $review->id)
                    ->where('platform', $row['platform'])
                    ->where('account_id', $row['account_id'])
                    ->where('campaign_id', $row['campaign_id'])
                    ->update(['economic_row' => json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
            }
            $now = now();
            DB::table('campaign_investment_closure_reviews')->where('id', $review->id)->update([
                'status' => 'approved', 'approved_by' => $user->id, 'approved_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('campaign_investment_closure_events')->insert([
                'closure_id' => $closure->id,
                'event' => 'economic_review_approved',
                'from_status' => 'closed',
                'to_status' => 'closed',
                'actor_id' => $user->id,
                'metadata' => json_encode(['review_id' => $review->id, 'review_version' => $version], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['review_id' => (int) $review->id, 'version' => $version, 'status' => 'approved', 'month' => $closure->month];
        }));

        $this->invalidateDashboardCache();

        return $result;
    }

    /** Merge every approved review in version order; the certified snapshot is never changed. */
    public function effectiveEconomicRows(int $closureId, array $snapshotRows, ?int $snapshotVersion = null): array
    {
        if (! Schema::hasTable('campaign_investment_closure_reviews')) {
            return $snapshotRows;
        }
        $rows = [];
        foreach ($snapshotRows as $row) {
            if (is_array($row)) {
                $rows[$this->economicIdentity($row)] = $row;
            }
        }
        $reviewRows = DB::table('campaign_investment_closure_review_rows as rr')
            ->join('campaign_investment_closure_reviews as r', 'r.id', '=', 'rr.review_id')
            ->where('r.closure_id', $closureId)->where('r.status', 'approved')
            ->when($snapshotVersion !== null, fn ($query) => $query->where(function ($query) use ($snapshotVersion): void {
                $query->where('r.base_snapshot_version', $snapshotVersion)->orWhere('r.base_snapshot_version', 0);
            }))
            ->orderBy('r.version')->orderBy('rr.id')->get(['rr.economic_row']);
        foreach ($reviewRows as $reviewRow) {
            $row = json_decode((string) $reviewRow->economic_row, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($row)) {
                $rows[$this->economicIdentity($row)] = $row;
            }
        }

        return array_values($rows);
    }

    public function close(string $month, ReportUser $user): array
    {
        return $this->openWindow->synchronized(fn (): array => DB::transaction(function () use ($month, $user): array {
            $monthDate = $this->month($month);
            $closure = DB::table('campaign_investment_closures')->where('month', $monthDate->toDateString())->lockForUpdate()->first();
            if ($closure?->status === 'closed') {
                throw new \LogicException('La inversión del mes ya está cerrada.');
            }

            $version = (int) ($closure?->snapshot_version ?? 0) + 1;
            $rows = $this->economicRows($monthDate);
            $now = now();

            if ($closure) {
                DB::table('campaign_investment_closures')->where('id', $closure->id)->update([
                    'status' => 'closed', 'snapshot_version' => $version, 'closed_by' => $user->id,
                    'closed_at' => $now, 'reopened_by' => null, 'reopened_at' => null, 'reopen_reason' => null, 'updated_at' => $now,
                ]);
                $closureId = $closure->id;
                $from = $closure->status;
            } else {
                $closureId = DB::table('campaign_investment_closures')->insertGetId([
                    'month' => $monthDate->toDateString(), 'status' => 'closed', 'snapshot_version' => $version,
                    'closed_by' => $user->id, 'closed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $from = 'open';
            }

            DB::table('campaign_investment_closure_snapshots')->insert([
                'closure_id' => $closureId, 'version' => $version,
                'economic_rows' => json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                'source_cutoff_at' => $now, 'rule_version' => self::RULE_VERSION, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('campaign_investment_closure_events')->insert([
                'closure_id' => $closureId, 'event' => 'closed', 'from_status' => $from, 'to_status' => 'closed',
                'actor_id' => $user->id, 'metadata' => json_encode(['snapshot_version' => $version], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'created_at' => $now, 'updated_at' => $now,
            ]);

            $this->invalidateDashboardCache();

            return $this->status($monthDate->toDateString());
        }));
    }

    public function reopen(string $month, string $reason, ReportUser $user): array
    {
        if (mb_strlen(trim($reason)) < 10) {
            throw new \InvalidArgumentException('El motivo de reapertura debe tener al menos 10 caracteres.');
        }

        return $this->openWindow->synchronized(fn (): array => DB::transaction(function () use ($month, $reason, $user): array {
            $closure = DB::table('campaign_investment_closures')->where('month', $this->month($month)->toDateString())->lockForUpdate()->first();
            if (! $closure || $closure->status !== 'closed') {
                throw new \LogicException('La inversión del mes no está cerrada.');
            }
            $now = now();
            DB::table('campaign_investment_closures')->where('id', $closure->id)->update([
                'status' => 'open', 'reopened_by' => $user->id, 'reopened_at' => $now, 'reopen_reason' => trim($reason), 'updated_at' => $now,
            ]);
            DB::table('campaign_investment_closure_events')->insert([
                'closure_id' => $closure->id, 'event' => 'reopened', 'from_status' => 'closed', 'to_status' => 'open',
                'actor_id' => $user->id, 'reason' => trim($reason), 'created_at' => $now, 'updated_at' => $now,
            ]);

            $this->invalidateDashboardCache();

            return $this->status($closure->month);
        }));
    }

    private function economicRows(CarbonImmutable $month): array
    {
        return DB::table('campaign_platform_daily_metrics')
            ->where('metric_date', '>=', $month->toDateString())
            ->where('metric_date', '<', $month->addMonth()->toDateString())
            ->selectRaw('platform, account_id, MIN(account_name) as account_name, campaign_id, campaign_name,
                MIN(campaign_status) as campaign_status, MIN(campaign_effective_status) as campaign_effective_status,
                MIN(campaign_start_date) as campaign_start_date, MIN(campaign_end_date) as campaign_end_date,
                MIN(advertising_channel_type) as advertising_channel_type, MIN(advertising_channel_sub_type) as advertising_channel_sub_type,
                MAX(CASE WHEN COALESCE(spend, 0) > 0 THEN metric_date ELSE NULL END) as last_spend_date,
                SUM(spend) as spend, SUM(impressions) as impressions, SUM(clicks) as clicks,
                SUM(COALESCE(platform_leads, 0)) as platform_leads,
                SUM(CASE WHEN platform_leads IS NOT NULL THEN 1 ELSE 0 END) as platform_leads_rows,
                SUM(COALESCE(platform_conversions, 0)) as platform_conversions')
            ->groupBy('platform', 'account_id', 'campaign_id', 'campaign_name')
            ->get()->map(fn (object $row): array => (array) $row)->all();
    }

    private function latestReview(?int $closureId): ?array
    {
        if ($closureId === null || ! Schema::hasTable('campaign_investment_closure_reviews')) {
            return null;
        }
        $review = DB::table('campaign_investment_closure_reviews')->where('closure_id', $closureId)->orderByDesc('version')->first([
            'version', 'base_version', 'base_snapshot_version', 'status', 'reason', 'rule_version', 'source_cutoff_at', 'source_type', 'source_run_ids', 'authorization_reference', 'prepared_at', 'approved_at',
        ]);

        return $review === null ? null : (array) $review;
    }

    private function normalizeReviewRow(mixed $row): array
    {
        if (! is_array($row)) {
            throw new \InvalidArgumentException('Cada fila de revisión económica debe ser un objeto.');
        }
        $platform = trim((string) ($row['platform'] ?? ''));
        $accountId = trim((string) ($row['account_id'] ?? ''));
        $campaignId = trim((string) ($row['campaign_id'] ?? ''));
        $campaignName = trim((string) ($row['campaign_name'] ?? ''));
        if (! in_array($platform, ['meta', 'google_ads'], true) || $accountId === '' || $campaignId === '' || $campaignName === '') {
            throw new \InvalidArgumentException('La identidad de una fila debe contener plataforma, cuenta y campaña.');
        }
        foreach (['spend', 'impressions', 'clicks', 'platform_leads', 'platform_leads_rows', 'platform_conversions'] as $field) {
            if (! array_key_exists($field, $row) || ! is_numeric($row[$field]) || ! is_finite((float) $row[$field]) || (float) $row[$field] < 0) {
                throw new \InvalidArgumentException('La revisión contiene importes o métricas no numéricas.');
            }
        }

        return array_merge([
            'account_name' => null, 'campaign_status' => null, 'campaign_effective_status' => null,
            'campaign_start_date' => null, 'campaign_end_date' => null, 'advertising_channel_type' => null,
            'advertising_channel_sub_type' => null, 'last_spend_date' => null, 'campaign_source_type' => 'platform_campaign',
        ], $row, [
            'platform' => $platform, 'account_id' => $accountId, 'campaign_id' => $campaignId, 'campaign_name' => $campaignName,
        ]);
    }

    private function economicIdentity(array $row): string
    {
        return implode('|', [
            (string) ($row['platform'] ?? ''), (string) ($row['account_id'] ?? ''),
            (string) ($row['campaign_id'] ?? ''),
        ]);
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function validateReviewEvidence(
        CarbonImmutable $month,
        array $rows,
        string $sourceType,
        array $sourceRunIds,
        CarbonImmutable $sourceCutoff,
        ?string $authorizationReference,
    ): array {
        if (! in_array($sourceType, ['provider', 'manual_adjustment'], true)) {
            throw new \InvalidArgumentException('El origen de la revisión económica no es válido.');
        }

        $configuredPairs = [];
        foreach (CampaignBusinessScope::accountPairs(CampaignBusinessScope::CONSOLIDATED) as $pair) {
            $configuredPairs[$pair['platform'].'|'.$pair['account_id']] = true;
        }
        foreach ($rows as &$row) {
            $pair = $row['platform'].'|'.$row['account_id'];
            if (! isset($configuredPairs[$pair])) {
                throw new \InvalidArgumentException('La revisión contiene una cuenta publicitaria que no pertenece a un negocio configurado.');
            }
            $row['economic_source_type'] = $sourceType === 'provider' ? 'provider_verified' : 'manual_adjustment';
        }
        unset($row);

        if ($sourceType === 'manual_adjustment') {
            if (mb_strlen(trim((string) $authorizationReference)) < 10) {
                throw new \InvalidArgumentException('Una corrección manual requiere una referencia de autorización auditable.');
            }

            return $rows;
        }

        $sourceRunIds = array_values(array_unique(array_filter(array_map('intval', $sourceRunIds), static fn (int $id): bool => $id > 0)));
        if ($sourceRunIds === []) {
            throw new \InvalidArgumentException('Una revisión de proveedor requiere ejecuciones de origen explícitas.');
        }
        $runs = DB::table('report_sync_runs')->whereIn('id', $sourceRunIds)
            ->where('dataset', 'campaign_platform_daily_metrics')->where('status', 'completed')
            ->whereNotNull('completed_at')->whereNotNull('source_cutoff_at')->get();
        if ($runs->count() !== count($sourceRunIds)) {
            throw new \InvalidArgumentException('La evidencia de proveedor no contiene ejecuciones completadas válidas.');
        }

        $monthStart = $month->startOfMonth()->toDateString();
        $monthEnd = $month->addMonth()->startOfMonth()->toDateString();
        $coveredPairs = [];
        foreach ($runs as $run) {
            if (CarbonImmutable::parse($run->source_cutoff_at)->lessThan($sourceCutoff)) {
                continue;
            }
            if (! $this->providerRunCoversMonth($run, $monthStart, $monthEnd)) {
                continue;
            }
            $stats = $this->decodeIds($run->stats);
            foreach ($stats as $accountId) {
                $coveredPairs[$run->source.'|'.$accountId] = true;
            }
        }
        foreach ($rows as $row) {
            if (! isset($coveredPairs[$row['platform'].'|'.$row['account_id']])) {
                throw new \InvalidArgumentException('La evidencia de proveedor no cubre la plataforma, cuenta y mes de una de las filas.');
            }
        }

        $metrics = DB::table('campaign_platform_daily_metrics')
            ->where('metric_date', '>=', $monthStart)->where('metric_date', '<', $monthEnd)
            ->whereIn('platform', array_values(array_unique(array_column($rows, 'platform'))))
            ->whereIn('campaign_id', array_values(array_unique(array_column($rows, 'campaign_id'))))
            ->selectRaw('platform, account_id, campaign_id, SUM(COALESCE(spend, 0)) as spend, SUM(COALESCE(impressions, 0)) as impressions, SUM(COALESCE(clicks, 0)) as clicks, SUM(COALESCE(platform_leads, 0)) as platform_leads, SUM(CASE WHEN platform_leads IS NOT NULL THEN 1 ELSE 0 END) as platform_leads_rows, SUM(COALESCE(platform_conversions, 0)) as platform_conversions')
            ->groupBy('platform', 'account_id', 'campaign_id')->get()->keyBy(fn (object $row): string => implode('|', [$row->platform, $row->account_id, $row->campaign_id]));
        foreach ($rows as $row) {
            $metric = $metrics->get($this->economicIdentity($row));
            if ($metric === null || ! $this->providerMetricsMatch($row, $metric)) {
                throw new \InvalidArgumentException('Las métricas de proveedor no coinciden con el histórico local verificable para una identidad de campaña.');
            }
        }

        return $rows;
    }

    private function providerRunCoversMonth(object $run, string $monthStart, string $monthEnd): bool
    {
        $stats = is_string($run->stats ?? null) ? json_decode($run->stats, true) : $run->stats;
        if (is_array($stats) && (array_key_exists('range_start', $stats) || array_key_exists('range_end_exclusive', $stats))) {
            return ($stats['range_start'] ?? null) === $monthStart
                && ($stats['range_end_exclusive'] ?? null) === $monthEnd;
        }

        return is_string($run->period_start_at ?? null) && is_string($run->period_end_at ?? null)
            && substr($run->period_start_at, 0, 10) <= $monthStart
            && substr($run->period_end_at, 0, 10) >= $monthEnd;
    }

    private function providerMetricsMatch(array $row, object $metric): bool
    {
        foreach (['spend', 'impressions', 'clicks', 'platform_leads', 'platform_leads_rows', 'platform_conversions'] as $field) {
            if (abs((float) $row[$field] - (float) $metric->{$field}) > 0.00001) {
                return false;
            }
        }

        return true;
    }

    private function decodeIds(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        if (is_array($decoded) && isset($decoded['account_ids'])) {
            return array_values(array_unique(array_map('strval', $decoded['account_ids'])));
        }

        return is_array($decoded) ? array_values(array_unique(array_map('strval', $decoded))) : [];
    }

    private function month(string $month): CarbonImmutable
    {
        return CarbonImmutable::parse($month)->startOfMonth();
    }

    private function invalidateDashboardCache(): void
    {
        Cache::forever('campaign_dashboard_cache_version', ((int) Cache::get('campaign_dashboard_cache_version', 1)) + 1);
    }
}
