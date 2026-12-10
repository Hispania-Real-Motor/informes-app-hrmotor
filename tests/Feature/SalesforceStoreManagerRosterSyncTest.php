<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionRosterMember;
use App\Models\CommercialDelegationSnapshot;
use App\Models\SalesforceUser;
use App\Models\StoreManagerCommissionTarget;
use App\Services\Reports\CommercialCommissions\StoreManagerTeamRosterService;
use App\Services\Reports\CommercialCommissions\Sync\SalesforceStoreManagerRosterSyncService;
use App\Services\Reports\ReservationsSales\CommercialDelegationSnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesforceStoreManagerRosterSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_reconstructs_a_closed_month_from_snapshots_and_is_idempotent(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedUser('005000000000001', 'Comercial Alicante', active: false, delegation: 'Alicante');
        $from = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', 'Alicante', 'Alicante', $from, $to);

        $service = app(SalesforceStoreManagerRosterSyncService::class);
        $first = $service->sync($from, $to);

        $this->assertSame('completed', $first['status']);
        $this->assertSame(1, $first['inserted']);
        $this->assertSame(1, $first['verified_rows']);
        $this->assertSame(0, $first['provisional_rows']);
        $this->assertDatabaseCount('store_manager_commission_roster_members', 1);

        $member = CommercialCommissionRosterMember::query()->sole();
        $this->assertSame('alicante', $member->delegation_key);
        $this->assertSame(
            CommercialDelegationSnapshotService::SOURCE_OBSERVED,
            $member->source,
        );
        $this->assertTrue($member->history_verified);
        $this->assertSame($from->utc()->toDateTimeString(), $member->getRawOriginal('coverage_from'));
        $this->assertSame($to->utc()->toDateTimeString(), $member->getRawOriginal('coverage_to'));

        $second = $service->sync($from, $to);

        $this->assertSame(0, $second['inserted']);
        $this->assertSame(0, $second['updated']);
        $this->assertSame(1, $second['unchanged']);
        $this->assertDatabaseCount('store_manager_commission_roster_members', 1);
    }

    public function test_promotes_an_open_observation_when_salesforce_history_closes_the_interval(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedUser('005000000000001', 'Comercial Alicante', active: true, delegation: 'Alicante');
        $from = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', 'Alicante', 'Alicante', $from, null);

        $service = app(SalesforceStoreManagerRosterSyncService::class);
        $first = $service->sync($from, $to);

        $this->assertSame(1, $first['inserted']);
        $this->assertSame(1, $first['provisional_rows']);
        $this->assertNull(CommercialCommissionRosterMember::query()->sole()->getRawOriginal('coverage_to'));

        CommercialDelegationSnapshot::query()->sole()->update([
            'observed_until' => $to->utc()->toDateTimeString(),
            'open_marker' => null,
        ]);
        $second = $service->sync($from, $to);

        $this->assertSame(0, $second['inserted']);
        $this->assertSame(1, $second['updated']);
        $this->assertSame(1, $second['verified_rows']);
        $this->assertTrue(CommercialCommissionRosterMember::query()->sole()->history_verified);
        $this->assertSame($to->utc()->toDateTimeString(), CommercialCommissionRosterMember::query()->sole()->getRawOriginal('coverage_to'));
    }

    public function test_verifies_an_open_snapshot_when_a_real_observation_reaches_beyond_month_end(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedUser('005000000000001', 'Comercial estable', active: true, delegation: 'Alicante');
        $from = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $lastObservedAt = CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', 'Alicante', 'Alicante', $from, null, $lastObservedAt);

        $result = app(SalesforceStoreManagerRosterSyncService::class)->sync($from, $to);
        $member = CommercialCommissionRosterMember::query()->sole();

        $this->assertSame(1, $result['verified_rows']);
        $this->assertSame(0, $result['provisional_rows']);
        $this->assertTrue($member->history_verified);
        $this->assertSame($lastObservedAt->utc()->toDateTimeString(), $member->getRawOriginal('coverage_to'));
        $this->assertArrayNotHasKey('open_snapshot_without_followup', $result['unresolved']);
        $this->assertArrayNotHasKey('open_snapshot_observed_before_month_end', $result['unresolved']);
    }

    public function test_does_not_certify_an_open_snapshot_without_a_real_later_observation(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedUser('005000000000001', 'Comercial sin seguimiento', active: true, delegation: 'Alicante');
        $from = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', 'Alicante', 'Alicante', $from, null);

        $result = app(SalesforceStoreManagerRosterSyncService::class)->sync($from, $to);
        $member = CommercialCommissionRosterMember::query()->sole();

        $this->assertSame(0, $result['verified_rows']);
        $this->assertSame(1, $result['provisional_rows']);
        $this->assertFalse($member->history_verified);
        $this->assertNull($member->getRawOriginal('coverage_to'));
        $this->assertSame(1, $result['unresolved']['open_snapshot_without_followup'] ?? 0);
    }

    public function test_keeps_an_open_snapshot_provisional_when_the_last_observation_is_before_month_end(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedUser('005000000000001', 'Comercial con seguimiento incompleto', active: true, delegation: 'Alicante');
        $from = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $lastObservedAt = CarbonImmutable::parse('2026-11-20 09:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', 'Alicante', 'Alicante', $from, null, $lastObservedAt);

        $result = app(SalesforceStoreManagerRosterSyncService::class)->sync($from, $to);
        $member = CommercialCommissionRosterMember::query()->sole();

        $this->assertSame(0, $result['verified_rows']);
        $this->assertSame(1, $result['provisional_rows']);
        $this->assertFalse($member->history_verified);
        $this->assertSame($lastObservedAt->utc()->toDateTimeString(), $member->getRawOriginal('coverage_to'));
        $this->assertSame(1, $result['unresolved']['open_snapshot_observed_before_month_end'] ?? 0);
    }

    public function test_observation_after_a_transfer_keeps_the_closed_month_on_the_original_store(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedTarget('murcia', 'Murcia');
        $this->seedUser('005000000000001', 'Comercial trasladado después', active: true, delegation: 'Murcia');
        $monthStart = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $monthEnd = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $transferObservedAt = CarbonImmutable::parse('2026-12-02 09:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', 'Alicante', 'Alicante', $monthStart, $transferObservedAt, $transferObservedAt);
        $this->seedSnapshot('005000000000001', 'Murcia', 'Murcia', $transferObservedAt, null, CarbonImmutable::parse('2026-12-10 09:00:00', 'Europe/Madrid'));

        $result = app(SalesforceStoreManagerRosterSyncService::class)->sync($monthStart, $monthEnd);
        $member = CommercialCommissionRosterMember::query()->sole();

        $this->assertSame(1, $result['verified_rows']);
        $this->assertSame('alicante', $member->delegation_key);
        $this->assertTrue($member->history_verified);
        $this->assertSame($transferObservedAt->utc()->toDateTimeString(), $member->getRawOriginal('coverage_to'));
    }

    public function test_does_not_use_current_delegation_as_retrospective_evidence(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedUser('005000000000001', 'Comercial sin fuente histórica', active: true, delegation: 'Alicante');
        $from = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', null, null, $from, null, CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Madrid'));

        $result = app(SalesforceStoreManagerRosterSyncService::class)->sync($from, $to);

        $this->assertDatabaseCount('store_manager_commission_roster_members', 0);
        $this->assertSame(1, $result['unresolved']['missing_delegation'] ?? 0);
        $this->assertSame(0, $result['verified_rows']);
    }

    public function test_preloads_targets_and_roster_rows_without_queries_per_member(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $from = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        foreach (range(1, 25) as $index) {
            $userId = sprintf('005%012d', $index);
            $this->seedUser($userId, 'Comercial '.$index, active: false, delegation: 'Alicante');
            $this->seedSnapshot($userId, 'Alicante', 'Alicante', $from, $to);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = app(SalesforceStoreManagerRosterSyncService::class)->sync($from, $to);
        $queries = DB::getQueryLog();
        $selectsFrom = static fn (string $table): int => collect($queries)
            ->filter(function (array $query) use ($table): bool {
                $sql = strtolower(preg_replace('/\s+/', ' ', trim($query['query'])) ?? '');
                $tablePattern = preg_quote(strtolower($table), '/');

                return str_starts_with($sql, 'select')
                    && preg_match('/\bfrom\s+["`]?'.$tablePattern.'["`]?\b/', $sql) === 1;
            })
            ->count();

        $this->assertSame(25, $result['inserted']);
        $this->assertSame(1, $selectsFrom('store_manager_commission_targets'), 'targets');
        $this->assertSame(1, $selectsFrom('store_manager_commission_roster_members'), 'roster');
        $this->assertSame(1, $selectsFrom('salesforce_users'), 'users');
    }

    public function test_missing_observation_schema_is_reported_as_a_technical_failure(): void
    {
        $migration = require database_path('migrations/2026_12_10_110000_add_last_observed_at_to_commercial_delegation_snapshots.php');
        $migration->down();

        try {
            $result = app(SalesforceStoreManagerRosterSyncService::class)->sync(
                CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid'),
                CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid'),
            );

            $this->assertSame('technical_failure', $result['status']);
            $this->assertSame('schema_missing', $result['technical_reason']);
            $this->assertContains('commercial_delegation_snapshots.last_observed_at', $result['missing_schema']);
        } finally {
            $migration->up();
        }
    }

    public function test_keeps_partial_history_provisional_and_does_not_use_current_delegation_for_a_closed_gap(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedUser('005000000000001', 'Comercial Alicante', active: true, delegation: 'Alicante');
        $from = CarbonImmutable::parse('2026-11-15 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', 'Alicante', 'Alicante', $from, $to);

        $service = app(SalesforceStoreManagerRosterSyncService::class);
        $result = $service->sync(
            CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid'),
            $to,
        );

        $member = CommercialCommissionRosterMember::query()->sole();
        $this->assertSame(0, $result['verified_rows']);
        $this->assertSame(1, $result['provisional_rows']);
        $this->assertFalse($member->history_verified);
        $this->assertSame($from->utc()->toDateTimeString(), $member->getRawOriginal('coverage_from'));
        $this->assertSame($to->utc()->toDateTimeString(), $member->getRawOriginal('coverage_to'));
        $this->assertSame(1, $result['unresolved']['incomplete_history'] ?? 0);

        CommercialCommissionRosterMember::query()->delete();
        CommercialDelegationSnapshot::query()->delete();
        $this->seedSnapshot(
            '005000000000001',
            null,
            null,
            CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid'),
            CarbonImmutable::parse('2026-11-10 00:00:00', 'Europe/Madrid'),
        );

        $gapResult = $service->sync(
            CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid'),
            $to,
        );

        $this->assertDatabaseCount('store_manager_commission_roster_members', 0);
        $this->assertSame(1, $gapResult['unresolved']['missing_delegation'] ?? 0);
    }

    public function test_keeps_intervals_for_a_transfer_but_does_not_certify_two_stores_as_one_team(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedTarget('murcia', 'Murcia');
        $this->seedUser('005000000000001', 'Comercial trasladado', active: false, delegation: 'Murcia');
        $monthStart = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $transfer = CarbonImmutable::parse('2026-11-15 00:00:00', 'Europe/Madrid');
        $monthEnd = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', 'Alicante', 'Alicante', $monthStart, $transfer);
        $this->seedSnapshot('005000000000001', 'Murcia', 'Murcia', $transfer, $monthEnd);

        $result = app(SalesforceStoreManagerRosterSyncService::class)->sync($monthStart, $monthEnd);
        $members = CommercialCommissionRosterMember::query()->orderBy('coverage_from')->get();

        $this->assertSame(2, $result['inserted']);
        $this->assertSame(2, $result['provisional_rows']);
        $this->assertSame(0, $result['verified_rows']);
        $this->assertCount(2, $members);
        $this->assertFalse($members[0]->history_verified);
        $this->assertFalse($members[1]->history_verified);
        $this->assertSame(
            $members[0]->getRawOriginal('coverage_to'),
            $members[1]->getRawOriginal('coverage_from'),
        );
        $this->assertSame(1, $result['unresolved']['contradictory_store_history'] ?? 0);
    }

    public function test_does_not_assign_the_ambiguous_malga_value_to_any_malaga_store(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('malaga-ortega', 'Málaga Ortega');
        $this->seedTarget('malaga-almacha', 'Málaga Almacha');
        $this->seedTarget('malaga-santa-barbara', 'Málaga Santa Bárbara');
        $this->seedUser('005000000000001', 'Comercial Málaga', active: true, delegation: 'Malga');
        $from = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');
        $this->seedSnapshot('005000000000001', 'Málaga', 'Malga', $from, $to);

        $result = app(SalesforceStoreManagerRosterSyncService::class)->sync($from, $to);

        $this->assertDatabaseCount('store_manager_commission_roster_members', 0);
        $this->assertSame(1, $result['unresolved']['ambiguous_store'] ?? 0);
        $this->assertSame(0, $result['verified_rows']);
    }

    public function test_preserves_manual_and_automatic_evidence_and_marks_their_contradiction_pending(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Europe/Madrid'));
        $this->seedTarget('alicante', 'Alicante');
        $this->seedTarget('murcia', 'Murcia');
        $this->seedUser('005000000000001', 'Comercial conciliado', active: true, delegation: 'Murcia');
        $from = CarbonImmutable::parse('2026-11-01 00:00:00', 'Europe/Madrid');
        $to = CarbonImmutable::parse('2026-12-01 00:00:00', 'Europe/Madrid');

        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'alicante',
            'delegation_name' => 'Alicante',
            'salesforce_user_id' => '005000000000001',
            'member_name' => 'Comercial conciliado',
            'coverage_from' => $from->utc()->toDateTimeString(),
            'coverage_to' => $to->utc()->toDateTimeString(),
            'source' => 'direction_confirmation',
            'evidence_reference' => 'manual-test',
            'recorded_by' => 'test',
            'history_verified' => true,
        ]);
        $this->seedSnapshot('005000000000001', 'Murcia', 'Murcia', $from, $to);

        $result = app(SalesforceStoreManagerRosterSyncService::class)->sync($from, $to);

        $this->assertSame(2, CommercialCommissionRosterMember::query()->count());
        $this->assertSame(1, $result['conflicts']);
        $this->assertSame(1, $result['unresolved']['contradictory_roster_evidence'] ?? 0);
        $this->assertDatabaseHas('store_manager_commission_roster_members', [
            'source' => CommercialDelegationSnapshotService::SOURCE_OBSERVED,
            'delegation_key' => 'murcia',
            'history_verified' => true,
        ]);

        $roster = app(StoreManagerTeamRosterService::class)->resolve($from, ['Alicante', 'Murcia']);
        $this->assertSame('pending', $roster['alicante']['status']);
        $this->assertSame('pending', $roster['murcia']['status']);
        $this->assertSame('conflict', $roster['alicante']['observed_members']['005000000000001']['verification_status']);
        $this->assertSame('conflict', $roster['murcia']['observed_members']['005000000000001']['verification_status']);
    }

    private function seedTarget(string $storeKey, string $storeName): void
    {
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Norte',
            'store_key' => $storeKey,
            'store_name' => $storeName,
            'delivery_target' => 10,
            'purchase_target' => 10,
            'source_sha256' => hash('sha256', $storeKey),
            'source_label' => 'sync-test',
        ]);
    }

    private function seedUser(string $salesforceId, string $name, bool $active, ?string $delegation): void
    {
        SalesforceUser::query()->create([
            'salesforce_id' => $salesforceId,
            'name' => $name,
            'profile_name' => 'Compra/Venta',
            'user_delegation' => $delegation,
            'is_active' => $active,
        ]);
    }

    private function seedSnapshot(
        string $salesforceId,
        ?string $delegation,
        ?string $sourceValue,
        CarbonImmutable $from,
        ?CarbonImmutable $to,
        ?CarbonImmutable $lastObservedAt = null,
    ): void {
        CommercialDelegationSnapshot::query()->create([
            'salesforce_user_id' => $salesforceId,
            'delegation' => $delegation,
            'delegation_source_value' => $sourceValue,
            'zone' => 'Norte',
            'observed_from' => $from->utc()->toDateTimeString(),
            'observed_until' => $to?->utc()->toDateTimeString(),
            'last_observed_at' => ($lastObservedAt ?? ($to ?? null))?->utc()->toDateTimeString(),
            'source' => CommercialDelegationSnapshotService::SOURCE_OBSERVED,
        ]);
    }
}
