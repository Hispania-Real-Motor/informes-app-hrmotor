<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\CommercialCommissionAdjustment;
use App\Models\ReportUser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommercialCommissionAdjustmentService
{
    public function __construct(
        private readonly CommercialCommissionClosureService $closures,
    ) {}

    /**
     * Register a pending, auditable difference. This method never mutates a
     * dashboard or snapshot and never marks an adjustment as paid.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, ReportUser $actor): CommercialCommissionAdjustment
    {
        $originalAmount = round((float) $data['original_amount'], 2);
        $correctAmount = round((float) $data['correct_amount'], 2);
        $pendingDifference = round($correctAmount - $originalAmount, 2);
        $submittedAmount = round((float) ($data['amount'] ?? 0), 2);
        $submittedDifference = array_key_exists('pending_difference', $data)
            ? round((float) $data['pending_difference'], 2)
            : $submittedAmount;

        if (abs($pendingDifference - $submittedAmount) > 0.009
            || abs($pendingDifference - $submittedDifference) > 0.009) {
            throw ValidationException::withMessages([
                'amount' => 'El importe solicitado debe coincidir con la diferencia entre el importe correcto y el original.',
                'pending_difference' => 'La diferencia pendiente debe ser importe correcto menos importe original.',
            ]);
        }

        if (abs($pendingDifference) < 0.005) {
            throw ValidationException::withMessages([
                'amount' => 'No se registra un ajuste con diferencia económica cero.',
            ]);
        }

        $idempotencyKey = $this->idempotencyKey($data);
        $applicationMonth = $this->closures->nextOpenMonth($data['application_month'] ?? null);
        $context = [
            'schema_version' => 1,
            'source' => 'manual_audited_adjustment',
            'operation_id' => trim((string) $data['operation_id']),
            'concept' => trim((string) $data['concept']),
            'idempotency_key' => $idempotencyKey,
            'beneficiary' => [
                'salesforce_id' => trim((string) $data['beneficiary_salesforce_id']),
                'name' => trim((string) $data['beneficiary_name']),
            ],
            'vehicle_plate' => trim((string) $data['vehicle_plate']),
            'purchase_opportunity_id' => trim((string) $data['purchase_opportunity_id']),
            'exit_opportunity_id' => trim((string) $data['exit_opportunity_id']),
            'original_accrual_month' => $data['original_month'],
            'requested_application_month' => $data['application_month'] ?? null,
            'effective_application_month' => $applicationMonth,
            'original_amount' => $originalAmount,
            'correct_amount' => $correctAmount,
            'pending_difference' => $pendingDifference,
            'authorization_reference' => trim((string) $data['authorization_reference']),
            'responsible_actor' => [
                'label' => trim((string) $data['responsible_actor']),
                'report_user_id' => $actor->id,
                'report_user_name' => $actor->name,
            ],
            'verification_mode' => 'read_only_snapshot_and_adjustment_precheck_required',
        ];

        $existing = CommercialCommissionAdjustment::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();
        if ($existing !== null) {
            $this->assertSameEvidence($existing, $context, $pendingDifference);

            return $existing;
        }

        try {
            return DB::transaction(fn (): CommercialCommissionAdjustment => CommercialCommissionAdjustment::query()->create([
                'operation_id' => trim((string) $data['operation_id']),
                'idempotency_key' => $idempotencyKey,
                'original_month' => $data['original_month'],
                'application_month' => $applicationMonth,
                'amount' => $pendingDifference,
                'reason' => trim((string) $data['reason']),
                'status' => 'pending',
                'created_by' => $actor->id,
                'source_context' => $context,
            ]));
        } catch (UniqueConstraintViolationException) {
            $existing = CommercialCommissionAdjustment::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing === null) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'No se pudo resolver el ajuste concurrente. Revise el registro antes de reintentar.',
                ]);
            }

            $this->assertSameEvidence($existing, $context, $pendingDifference);

            return $existing;
        }
    }

    /** @param array<string, mixed> $data */
    private function idempotencyKey(array $data): string
    {
        return hash('sha256', implode('|', [
            trim((string) $data['beneficiary_salesforce_id']),
            trim((string) $data['concept']),
            trim((string) $data['vehicle_plate']),
            trim((string) $data['purchase_opportunity_id']),
            trim((string) $data['exit_opportunity_id']),
            trim((string) $data['original_month']),
        ]));
    }

    /** @param array<string, mixed> $context */
    private function assertSameEvidence(CommercialCommissionAdjustment $existing, array $context, float $difference): void
    {
        $existingContext = is_array($existing->source_context) ? $existing->source_context : [];
        $sameIdentity = data_get($existingContext, 'beneficiary.salesforce_id') === data_get($context, 'beneficiary.salesforce_id')
            && data_get($existingContext, 'concept') === data_get($context, 'concept')
            && data_get($existingContext, 'purchase_opportunity_id') === data_get($context, 'purchase_opportunity_id')
            && data_get($existingContext, 'exit_opportunity_id') === data_get($context, 'exit_opportunity_id')
            && data_get($existingContext, 'vehicle_plate') === data_get($context, 'vehicle_plate')
            && abs((float) $existing->amount - $difference) < 0.005;

        if (! $sameIdentity) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Ya existe un ajuste con esta identidad económica y evidencia incompatible.',
            ]);
        }
    }
}
