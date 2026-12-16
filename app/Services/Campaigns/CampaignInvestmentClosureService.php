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
    public function prepareReview(string $month, array $rows, ReportUser $user, string $reason, string $sourceCutoffAt): array
    {
        if (mb_strlen(trim($reason)) < 10) {
            throw new \InvalidArgumentException('El motivo de la revisión económica debe tener al menos 10 caracteres.');
        }
        if ($rows === []) {
            throw new \InvalidArgumentException('La revisión económica debe contener al menos una fila.');
        }

        return $this->openWindow->synchronized(fn (): array => DB::transaction(function () use ($month, $rows, $user, $reason, $sourceCutoffAt): array {
            $monthDate = $this->month($month);
            $closure = DB::table('campaign_investment_closures')->where('month', $monthDate->toDateString())->lockForUpdate()->first();
            if ($closure?->status !== 'closed') {
                throw new \LogicException('Solo se pueden revisar meses económicos cerrados.');
            }

            $snapshot = DB::table('campaign_investment_closure_snapshots')
                ->where('closure_id', $closure->id)->where('version', $closure->snapshot_version)->first('economic_rows');
            $snapshotRows = json_decode((string) ($snapshot?->economic_rows ?? ''), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($snapshotRows) || $snapshotRows === []) {
                throw new \LogicException('El snapshot certificado no permite preparar una revisión.');
            }

            $baseRows = [];
            foreach ($snapshotRows as $snapshotRow) {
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

            $version = ((int) DB::table('campaign_investment_closure_reviews')
                ->where('closure_id', $closure->id)->max('version')) + 1;
            $now = now();
            $reviewId = DB::table('campaign_investment_closure_reviews')->insertGetId([
                'closure_id' => $closure->id,
                'version' => $version,
                'status' => 'prepared',
                'reason' => trim($reason),
                'source_cutoff_at' => CarbonImmutable::parse($sourceCutoffAt)->toDateTimeString(),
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

            return ['review_id' => (int) $reviewId, 'version' => $version, 'status' => 'prepared', 'month' => $monthDate->toDateString()];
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

    /** Merge only the latest approved review into a read model; the certified snapshot is never changed. */
    public function effectiveEconomicRows(int $closureId, array $snapshotRows): array
    {
        if (! Schema::hasTable('campaign_investment_closure_reviews')) {
            return $snapshotRows;
        }
        $review = DB::table('campaign_investment_closure_reviews')
            ->where('closure_id', $closureId)->where('status', 'approved')->orderByDesc('version')->first(['id', 'version']);
        if ($review === null) {
            return $snapshotRows;
        }
        $rows = [];
        foreach ($snapshotRows as $row) {
            if (is_array($row)) {
                $rows[$this->economicIdentity($row)] = $row;
            }
        }
        $reviewRows = DB::table('campaign_investment_closure_review_rows')->where('review_id', $review->id)->get('economic_row');
        foreach ($reviewRows as $reviewRow) {
            $row = json_decode((string) $reviewRow->economic_row, true, 512, JSON_THROW_ON_ERROR);
            $rows[$this->economicIdentity($row)] = $row;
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
            'version', 'status', 'reason', 'rule_version', 'source_cutoff_at', 'prepared_at', 'approved_at',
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
            if (! array_key_exists($field, $row) || ! is_numeric($row[$field])) {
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
            (string) ($row['campaign_id'] ?? ''), (string) ($row['campaign_name'] ?? ''),
        ]);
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
