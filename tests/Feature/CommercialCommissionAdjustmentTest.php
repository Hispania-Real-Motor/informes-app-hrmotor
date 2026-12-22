<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionAdjustment;
use App\Models\ReportUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommercialCommissionAdjustmentTest extends TestCase
{
    use RefreshDatabase;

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
        $this->assertSame('read_only_snapshot_and_adjustment_precheck_required', data_get($adjustment->source_context, 'verification_mode'));

        $this->post(route('reports.commercial-commissions.adjustments.store'), $data)
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, 'no se ha creado un duplicado'));

        $this->assertDatabaseCount('commercial_commission_adjustments', 1);
        $this->assertSame($adjustment->id, CommercialCommissionAdjustment::query()->firstOrFail()->id);
    }

    public function test_adjustment_rejects_an_inconsistent_difference_and_zero_difference(): void
    {
        $inconsistent = [...$this->validAdjustmentData(), 'pending_difference' => '19.99'];

        $this->post(route('reports.commercial-commissions.adjustments.store'), $inconsistent)
            ->assertSessionHasErrors('pending_difference');

        $inconsistentAmount = [...$this->validAdjustmentData(), 'amount' => '19.99'];

        $this->post(route('reports.commercial-commissions.adjustments.store'), $inconsistentAmount)
            ->assertSessionHasErrors('amount');

        $zero = [...$this->validAdjustmentData(), 'original_amount' => '20.00', 'correct_amount' => '20.00', 'amount' => '0.00', 'pending_difference' => '0.00'];

        $this->post(route('reports.commercial-commissions.adjustments.store'), $zero)
            ->assertSessionHasErrors('amount');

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
            'original_amount' => '50.00',
            'correct_amount' => '70.00',
            'amount' => '20.00',
            'pending_difference' => '20.00',
            'authorization_reference' => 'AUDIT-TEST-001',
            'responsible_actor' => 'Auditoría de prueba',
            'reason' => 'Diferencia validada contra snapshot y evidencia de operaciones firmadas.',
        ];
    }
}
