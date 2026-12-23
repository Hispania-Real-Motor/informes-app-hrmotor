<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionAdjustment;
use App\Models\CommercialCommissionClosure;
use App\Models\CommercialCommissionSnapshot;
use App\Models\ReportUser;
use App\Models\SalesforceOpportunity;
use App\Models\SalesforceUser;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommercialCommissionAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SalesforceUser::query()->create([
            'salesforce_id' => '005-test-beneficiary',
            'name' => 'Beneficiario de prueba',
            'profile_name' => 'Standard User',
            'is_active' => true,
            'commission_appraiser' => true,
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'OP-PURCHASE-001',
            'name' => 'Tasación de prueba',
            'owner_id' => '005-test-beneficiary',
            'owner_name' => 'Beneficiario de prueba',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-05',
            'appraised_vehicle_id' => 'VEHICLE-TEST-001',
            'appraised_vehicle_plate' => 'TEST123',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'OP-EXIT-001',
            'name' => 'Venta de prueba',
            'owner_id' => '005-other-owner',
            'owner_name' => 'Otro propietario',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-28',
            'vehicle_interest_id' => 'VEHICLE-TEST-001',
            'vehicle_plate' => 'TEST123',
        ]);

        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-10',
            'closure_scope' => CommercialCommissionClosure::SCOPE_COMMERCIALS,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
            'component_statuses' => [
                'sales' => true,
                'purchases' => true,
                'cancellations' => true,
                'reviews' => true,
                'adjustments' => true,
            ],
            'issues' => [],
            'data_cutoff_at' => now(),
            'formula_version' => 'adjustment-test',
            'snapshot_version' => 1,
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => '2026-10',
            'version' => 1,
            'formula_version' => 'adjustment-test',
            'data_cutoff_at' => now(),
            'created_at' => now(),
            'payload' => [
                'commercials' => [
                    'month' => '2026-10',
                    'summary_rows' => [[
                        'commercial_id' => '005-test-beneficiary',
                        'details' => [
                            'appraiser_speed' => [
                                [
                                    'owner_id' => '005-test-beneficiary',
                                    'purchase_opportunity_id' => 'OP-PURCHASE-001',
                                    'sale_opportunity_id' => 'OP-EXIT-001',
                                    'vehicle_plate' => 'TEST123',
                                    'purchase_date' => '2026-10-05',
                                    'sale_date' => '2026-10-28',
                                    'days_to_sale' => 23,
                                    'commission_amount' => 0.0,
                                ],
                                [
                                    'owner_id' => '005-test-beneficiary',
                                    'purchase_opportunity_id' => 'OP-PURCHASE-002',
                                    'sale_opportunity_id' => 'OP-EXIT-002',
                                    'vehicle_plate' => 'OTHER001',
                                    'purchase_date' => '2026-10-06',
                                    'sale_date' => '2026-10-29',
                                    'days_to_sale' => 23,
                                    'commission_amount' => 20.0,
                                ],
                                [
                                    'owner_id' => '005-test-beneficiary',
                                    'purchase_opportunity_id' => 'OP-PURCHASE-003',
                                    'sale_opportunity_id' => 'OP-EXIT-003',
                                    'vehicle_plate' => 'OTHER002',
                                    'purchase_date' => '2026-10-07',
                                    'sale_date' => '2026-11-06',
                                    'days_to_sale' => 30,
                                    'commission_amount' => 20.0,
                                ],
                                [
                                    'owner_id' => '005-test-beneficiary',
                                    'purchase_opportunity_id' => 'OP-PURCHASE-004',
                                    'sale_opportunity_id' => 'OP-EXIT-004',
                                    'vehicle_plate' => 'OTHER003',
                                    'purchase_date' => '2026-10-08',
                                    'sale_date' => '2026-12-07',
                                    'days_to_sale' => 60,
                                    'commission_amount' => 10.0,
                                ],
                            ],
                        ],
                    ]],
                ],
            ],
        ]);
    }

    public function test_admin_registers_a_pending_audited_adjustment_once_and_keeps_evidence(): void
    {
        $data = $this->validAdjustmentData();

        $this->post(route('reports.commercial-commissions.adjustments.store'), $data)
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, 'pendiente registrado'));

        $this->assertDatabaseCount('commercial_commission_adjustments', 1);
        $adjustment = CommercialCommissionAdjustment::query()->firstOrFail();

        $this->assertSame('pending', $adjustment->status);
        $this->assertSame('2026-11', $adjustment->application_month);
        $this->assertSame(20.0, (float) $adjustment->amount);
        $this->assertSame('005-test-beneficiary', data_get($adjustment->source_context, 'beneficiary.salesforce_id'));
        $this->assertSame('OP-EXIT-001', data_get($adjustment->source_context, 'exit_opportunity_id'));
        $this->assertSame('read_only_salesforce_evidence_and_definitive_snapshot_reconciliation', data_get($adjustment->source_context, 'verification_mode'));
        $this->assertSame(23, data_get($adjustment->source_context, 'evidence.days_to_sale'));
        $this->assertSame('commercial_snapshot', data_get($adjustment->source_context, 'original_amount_reconciliation.source'));
        $this->assertSame(1, data_get($adjustment->source_context, 'original_amount_reconciliation.snapshot_version'));
        $this->assertSame(0.0, (float) data_get($adjustment->source_context, 'original_amount'));

        $this->post(route('reports.commercial-commissions.adjustments.store'), $data)
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, 'no se ha creado un duplicado'));

        $this->assertDatabaseCount('commercial_commission_adjustments', 1);
        $this->assertSame($adjustment->id, CommercialCommissionAdjustment::query()->firstOrFail()->id);
    }

    public function test_authorization_and_external_application_are_separate_idempotent_states(): void
    {
        $this->post(route('reports.commercial-commissions.adjustments.store'), $this->validAdjustmentData())
            ->assertRedirect();
        $adjustment = CommercialCommissionAdjustment::query()->firstOrFail();

        $this->post(route('reports.commercial-commissions.adjustments.authorize', $adjustment), [
            'authorization_reason' => 'Autorización auditada para el importe acreditado.',
            'authorization_reference' => 'AUTH-TEST-001',
        ])->assertRedirect();
        $this->assertDatabaseHas('commercial_commission_adjustments', [
            'id' => $adjustment->id,
            'status' => 'authorized',
            'authorization_reference' => 'AUTH-TEST-001',
        ]);

        $this->post(route('reports.commercial-commissions.adjustments.apply', $adjustment), [
            'application_reference' => 'PAYROLL-TEST-001',
        ])->assertRedirect();
        $this->assertDatabaseHas('commercial_commission_adjustments', [
            'id' => $adjustment->id,
            'status' => 'applied',
            'application_reference' => 'PAYROLL-TEST-001',
        ]);
    }

    public function test_adjustment_rejects_an_exit_that_does_not_match_the_incoming_vehicle(): void
    {
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'OP-EXIT-WRONG-001',
            'name' => 'Salida de otro vehículo',
            'owner_id' => '005-other-owner',
            'owner_name' => 'Otro propietario',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-10',
            'vehicle_interest_id' => 'VEHICLE-OTHER',
            'vehicle_plate' => 'OTHER123',
        ]);

        $this->post(route('reports.commercial-commissions.adjustments.store'), [
            ...$this->validAdjustmentData(),
            'exit_opportunity_id' => 'OP-EXIT-WRONG-001',
        ])->assertSessionHasErrors('evidence');

        $this->assertDatabaseCount('commercial_commission_adjustments', 0);
    }

    public function test_adjustment_rejects_an_inconsistent_difference_and_zero_difference(): void
    {
        $inconsistent = [...$this->validAdjustmentData(), 'pending_difference' => '19.99'];

        $this->post(route('reports.commercial-commissions.adjustments.store'), $inconsistent)
            ->assertSessionHasErrors('pending_difference');

        $inconsistentAmount = [...$this->validAdjustmentData(), 'amount' => '19.99'];

        $this->post(route('reports.commercial-commissions.adjustments.store'), $inconsistentAmount)
            ->assertSessionHasErrors('amount');

        $zero = [...$this->validAdjustmentData(), 'original_amount' => '0.00', 'correct_amount' => '0.00', 'amount' => '0.00', 'pending_difference' => '0.00'];

        $this->post(route('reports.commercial-commissions.adjustments.store'), $zero)
            ->assertSessionHasErrors('correct_amount');

        $this->assertDatabaseCount('commercial_commission_adjustments', 0);
    }

    public function test_adjustment_rejects_a_duplicate_when_the_legacy_record_has_no_idempotency_key_or_complete_evidence(): void
    {
        CommercialCommissionAdjustment::query()->create([
            'operation_id' => 'OP-PURCHASE-001',
            'original_month' => '2026-10',
            'application_month' => '2026-11',
            'amount' => 20.00,
            'reason' => 'Registro histórico sintético sin evidencia completa.',
            'status' => 'pending',
            'source_context' => [
                'schema_version' => 1,
                'concept' => 'appraiser_speed',
                'beneficiary' => ['salesforce_id' => '005-test-beneficiary'],
                'vehicle_plate' => 'TEST123',
                'purchase_opportunity_id' => 'OP-PURCHASE-001',
                'exit_opportunity_id' => 'OP-EXIT-001',
                'original_accrual_month' => '2026-10',
            ],
        ]);

        $this->post(route('reports.commercial-commissions.adjustments.store'), $this->validAdjustmentData())
            ->assertSessionHasErrors('idempotency_key');

        $this->assertDatabaseCount('commercial_commission_adjustments', 1);
    }

    public function test_adjustment_does_not_shift_to_or_write_into_a_frozen_application_month(): void
    {
        CommercialCommissionClosure::query()->create([
            'month' => '2026-11',
            'closure_scope' => CommercialCommissionClosure::SCOPE_COMMERCIALS,
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'component_statuses' => ['sales' => true],
            'issues' => [],
            'data_cutoff_at' => now(),
            'formula_version' => 'test',
            'snapshot_version' => 1,
        ]);

        $this->post(route('reports.commercial-commissions.adjustments.store'), $this->validAdjustmentData())
            ->assertSessionHasErrors('application_month');

        $this->assertDatabaseCount('commercial_commission_adjustments', 0);
    }

    public function test_idempotent_retry_rejects_changed_amount_context_instead_of_returning_the_old_record(): void
    {
        $data = $this->validAdjustmentData();
        $this->post(route('reports.commercial-commissions.adjustments.store'), $data)
            ->assertRedirect();

        $changedEvidenceContext = [
            ...$data,
            'authorization_reference' => 'AUDIT-TEST-002',
            'amount' => '20.00',
            'pending_difference' => '20.00',
        ];
        $this->post(route('reports.commercial-commissions.adjustments.store'), $changedEvidenceContext)
            ->assertSessionHasErrors('idempotency_key');

        $this->assertDatabaseCount('commercial_commission_adjustments', 1);
    }

    public function test_adjustment_rejects_an_arbitrary_original_amount_even_when_difference_matches(): void
    {
        $this->post(route('reports.commercial-commissions.adjustments.store'), [
            ...$this->validAdjustmentData(),
            'original_amount' => '50.00',
            'correct_amount' => '70.00',
        ])->assertSessionHasErrors('original_amount');

        $this->assertDatabaseCount('commercial_commission_adjustments', 0);
    }

    public function test_adjustment_reconciles_a_legacy_snapshot_when_the_first_exit_is_a_change(): void
    {
        SalesforceOpportunity::query()
            ->where('salesforce_id', 'OP-EXIT-001')
            ->update(['record_type_name' => 'Cambio']);

        $legacyDetail = $this->legacyAppraiserSpeedDetail();
        $this->assertNull($legacyDetail['sale_opportunity_id']);
        $this->assertNull($legacyDetail['sale_date']);
        $this->assertSame(0.0, $legacyDetail['commission_amount']);

        $snapshot = CommercialCommissionSnapshot::query()->firstOrFail();
        $snapshot->update([
            'payload' => [
                'commercials' => [
                    'month' => '2026-10',
                    'summary_rows' => [[
                        'commercial_id' => '005-test-beneficiary',
                        'details' => ['appraiser_speed' => [$legacyDetail]],
                    ]],
                ],
            ],
        ]);

        $data = $this->validAdjustmentData();
        $currentEvidence = app(CommercialCommissionDashboardService::class)
            ->appraiserSpeedAdjustmentEvidence($data);
        $this->assertSame('Cambio', data_get($currentEvidence, 'exit.record_type'));
        $this->assertSame(20.0, (float) data_get($currentEvidence, 'expected_amount'));

        $this->post(route('reports.commercial-commissions.adjustments.store'), $data)
            ->assertRedirect()
            ->assertSessionHas('status', fn (mixed $message): bool => is_string($message) && str_contains($message, 'pendiente registrado'));

        $adjustment = CommercialCommissionAdjustment::query()->firstOrFail();
        $this->assertSame(20.0, (float) $adjustment->amount);
        $this->assertSame('snapshot_purchase_detail_plus_current_change_evidence', data_get($adjustment->source_context, 'original_amount_reconciliation.reconciliation_mode'));
        $this->assertSame('definitive_snapshot_purchase_detail_and_local_first_change', data_get($adjustment->source_context, 'original_amount_reconciliation.evidence_type'));
        $this->assertSame(0.0, (float) data_get($adjustment->source_context, 'original_amount'));
        $this->assertSame('Cambio', data_get($adjustment->source_context, 'original_amount_reconciliation.current_exit_evidence.exit_operation_type'));
        $this->assertSame(20.0, (float) data_get($adjustment->source_context, 'original_amount_reconciliation.current_exit_evidence.expected_amount'));
        $this->assertNull(data_get($adjustment->source_context, 'original_amount_reconciliation.detail.sale_opportunity_id'));

        $snapshot->refresh();
        $this->assertNull(data_get($snapshot->payload, 'commercials.summary_rows.0.details.appraiser_speed.0.sale_opportunity_id'));
        $this->assertNull(data_get($snapshot->payload, 'commercials.summary_rows.0.details.appraiser_speed.0.sale_date'));
        $this->assertSame(0.0, (float) data_get($snapshot->payload, 'commercials.summary_rows.0.details.appraiser_speed.0.commission_amount'));

        $this->post(route('reports.commercial-commissions.adjustments.store'), $data)
            ->assertRedirect()
            ->assertSessionHas('status', fn (mixed $message): bool => is_string($message) && str_contains($message, 'no se ha creado un duplicado'));

        $this->assertDatabaseCount('commercial_commission_adjustments', 1);
    }

    public function test_adjustment_blocks_a_legacy_detail_with_incomplete_exit_evidence(): void
    {
        SalesforceOpportunity::query()
            ->where('salesforce_id', 'OP-EXIT-001')
            ->update(['record_type_name' => 'Cambio']);

        $legacyDetail = $this->legacyAppraiserSpeedDetail();
        $legacyDetail['sale_opportunity_id'] = 'OP-EXIT-001';

        CommercialCommissionSnapshot::query()->firstOrFail()->update([
            'payload' => [
                'commercials' => [
                    'month' => '2026-10',
                    'summary_rows' => [[
                        'commercial_id' => '005-test-beneficiary',
                        'details' => ['appraiser_speed' => [$legacyDetail]],
                    ]],
                ],
            ],
        ]);

        $this->post(route('reports.commercial-commissions.adjustments.store'), $this->validAdjustmentData())
            ->assertSessionHasErrors('original_amount');

        $this->assertDatabaseCount('commercial_commission_adjustments', 0);
    }

    public function test_adjustment_rejects_an_aggregate_snapshot_without_operation_level_detail(): void
    {
        $snapshot = CommercialCommissionSnapshot::query()->firstOrFail();
        $snapshot->update([
            'payload' => [
                'commercials' => [
                    'month' => '2026-10',
                    'summary_rows' => [[
                        'commercial_id' => '005-test-beneficiary',
                        'appraiser_speed_amount' => 50.0,
                        'details' => [],
                    ]],
                ],
            ],
        ]);

        $this->post(route('reports.commercial-commissions.adjustments.store'), $this->validAdjustmentData())
            ->assertSessionHasErrors('original_amount');

        $this->assertDatabaseCount('commercial_commission_adjustments', 0);
    }

    public function test_financial_and_viewer_profiles_cannot_manage_adjustments(): void
    {
        foreach ([ReportUser::ROLE_FINANCIAL, ReportUser::ROLE_VIEWER] as $role) {
            $user = ReportUser::query()->create([
                'name' => 'Restricted '.$role,
                'email' => $role.'-adjustments@example.test',
                'password' => 'testing-password',
                'role' => $role,
                'is_active' => true,
            ]);
            $session = [
                'informes_authenticated' => true,
                'report_user_id' => $user->id,
                'report_user_role' => $user->role,
                'report_user_email' => $user->email,
            ];

            $response = $this->withSession($session)
                ->get(route('reports.commercial-commissions.adjustments.index'));

            $this->assertContains($response->getStatusCode(), [302, 403]);
        }
    }

    /** @return array<string, string> */
    private function validAdjustmentData(): array
    {
        return [
            'operation_id' => 'OP-PURCHASE-001',
            'beneficiary_salesforce_id' => '005-test-beneficiary',
            'beneficiary_name' => 'Beneficiario de prueba',
            'concept' => 'appraiser_speed',
            'vehicle_plate' => 'TEST123',
            'purchase_opportunity_id' => 'OP-PURCHASE-001',
            'exit_opportunity_id' => 'OP-EXIT-001',
            'original_month' => '2026-10',
            'application_month' => '2026-11',
            'original_amount' => '0.00',
            'correct_amount' => '20.00',
            'amount' => '20.00',
            'pending_difference' => '20.00',
            'authorization_reference' => 'AUDIT-TEST-001',
            'responsible_actor' => 'Auditoría de prueba',
            'reason' => 'Diferencia validada contra snapshot y evidencia de operaciones firmadas.',
        ];
    }

    /**
     * Reproduce the historical appraiser-speed projector that produced the
     * October snapshot before Cambio exits were included. It queries the
     * actual test opportunities and intentionally filters exits to Venta, so
     * the fixture is generated from the legacy rule rather than hand-written.
     *
     * @return array<string, mixed>
     */
    private function legacyAppraiserSpeedDetail(): array
    {
        $purchase = SalesforceOpportunity::query()
            ->where('salesforce_id', 'OP-PURCHASE-001')
            ->firstOrFail();
        $purchaseDate = CarbonImmutable::parse($purchase->cv_signed_date)->startOfDay();
        $purchasePlate = (string) ($purchase->appraised_vehicle_plate ?: $purchase->vehicle_plate ?: '');
        $purchaseVehicleId = (string) ($purchase->appraised_vehicle_id ?: $purchase->vehicle_interest_id ?: '');

        $sale = SalesforceOpportunity::query()
            ->where('cv_signed', true)
            ->whereRaw("LOWER(COALESCE(stage_name, '')) <> ?", ['cerrada perdida'])
            ->get()
            ->filter(fn (SalesforceOpportunity $candidate): bool => strtolower(trim((string) $candidate->record_type_name)) === 'venta')
            ->filter(function (SalesforceOpportunity $candidate) use ($purchase, $purchaseDate, $purchasePlate, $purchaseVehicleId): bool {
                if (! $candidate->cv_signed_date
                    || (string) $candidate->salesforce_id === (string) $purchase->salesforce_id
                    || CarbonImmutable::parse($candidate->cv_signed_date)->startOfDay()->lessThanOrEqualTo($purchaseDate)) {
                    return false;
                }

                $candidatePlate = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', (string) $candidate->vehicle_plate) ?? '');

                return ($purchaseVehicleId !== '' && $purchaseVehicleId === (string) $candidate->vehicle_interest_id)
                    || ($purchasePlate !== '' && $purchasePlate === $candidatePlate);
            })
            ->sortBy(fn (SalesforceOpportunity $candidate): string => CarbonImmutable::parse($candidate->cv_signed_date)->startOfDay()->toDateString())
            ->first();

        $saleDate = $sale?->cv_signed_date ? CarbonImmutable::parse($sale->cv_signed_date)->startOfDay() : null;
        $days = $saleDate ? $purchaseDate->diffInDays($saleDate) : null;
        $band = $days === null ? 'No vendida' : ($days < 30 ? '<30' : ($days <= 60 ? '30-60' : '>60'));

        return [
            'owner_id' => (string) $purchase->owner_id,
            'vehicle_plate' => $purchasePlate,
            'purchase_opportunity_id' => (string) $purchase->salesforce_id,
            'purchase_opportunity_name' => (string) $purchase->name,
            'purchase_date' => $purchaseDate->toDateString(),
            'sale_opportunity_id' => $sale?->salesforce_id,
            'sale_opportunity_name' => $sale?->name,
            'sale_date' => $saleDate?->toDateString(),
            'days_to_sale' => $days,
            'incentive_band' => $band,
            'commission_amount' => $band === '<30' ? 20.0 : ($band === '30-60' ? 10.0 : 0.0),
        ];
    }
}
