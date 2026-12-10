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
    ): void {
        CommercialDelegationSnapshot::query()->create([
            'salesforce_user_id' => $salesforceId,
            'delegation' => $delegation,
            'delegation_source_value' => $sourceValue,
            'zone' => 'Norte',
            'observed_from' => $from->utc()->toDateTimeString(),
            'observed_until' => $to?->utc()->toDateTimeString(),
            'source' => CommercialDelegationSnapshotService::SOURCE_OBSERVED,
        ]);
    }
}
