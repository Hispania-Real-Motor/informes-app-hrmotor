<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\CommercialCommissionAdjustment;
use App\Models\CommercialCommissionClosure;
use App\Models\ReportUser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommercialCommissionAdjustmentService
{
    public function __construct(
        private readonly CommercialCommissionClosureService $closures,
        private readonly CommercialCommissionDashboardService $dashboard,
    ) {}

    /**
     * Register a pending, auditable difference. This method never mutates a
     * dashboard or snapshot and never marks an adjustment as paid.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, ReportUser $actor): CommercialCommissionAdjustment
    {
        $concept = strtolower(trim((string) ($data['concept'] ?? '')));
        if ($concept !== 'appraiser_speed') {
            throw ValidationException::withMessages([
                'concept' => 'El concepto no pertenece al catálogo de regularizaciones autorizadas.',
            ]);
        }

        $requestedApplicationMonth = trim((string) ($data['application_month'] ?? ''));
        if ($requestedApplicationMonth === '') {
            throw ValidationException::withMessages([
                'application_month' => 'El mes de aplicación debe indicarse explícitamente.',
            ]);
        }
        $applicationMonth = $this->closures->nextOpenMonth(
            $requestedApplicationMonth,
            CommercialCommissionClosure::SCOPE_COMMERCIALS,
        );
        if ($applicationMonth !== $requestedApplicationMonth) {
            throw ValidationException::withMessages([
                'application_month' => 'El mes solicitado está cerrado o congelado. No se desplaza la regularización automáticamente; indique otro mes de forma explícita.',
            ]);
        }
        $applicationStatus = $this->closures->status(
            $applicationMonth,
            CommercialCommissionClosure::SCOPE_COMMERCIALS,
        );
        if (($applicationStatus['is_prepared'] ?? false) === true
            && in_array($applicationStatus['status'] ?? null, [
                CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                CommercialCommissionClosure::STATUS_DEFINITIVE,
            ], true)) {
            throw ValidationException::withMessages([
                'application_month' => 'El mes de aplicación ya tiene un candidato o cierre congelado. Debe utilizarse un periodo abierto explícito.',
            ]);
        }

        $evidence = $this->dashboard->appraiserSpeedAdjustmentEvidence($data);
        $requestedBeneficiaryName = trim((string) ($data['beneficiary_name'] ?? ''));
        if ($this->normalizeName($requestedBeneficiaryName) !== $this->normalizeName((string) data_get($evidence, 'beneficiary.name'))) {
            throw ValidationException::withMessages([
                'beneficiary_name' => 'El nombre del beneficiario no coincide con la identidad Salesforce verificada.',
            ]);
        }

        $originalAmountReconciliation = $this->closures->reconcileAppraiserSpeedOriginal($data, $evidence);
        $reconciledOriginalAmount = round((float) $originalAmountReconciliation['original_amount'], 2);
        $submittedOriginalAmount = round((float) $data['original_amount'], 2);
        if (abs($submittedOriginalAmount - $reconciledOriginalAmount) > 0.009) {
            throw ValidationException::withMessages([
                'original_amount' => 'El importe original indicado no coincide con el snapshot o regularización previa reconciliada por operación.',
            ]);
        }

        $originalAmount = $reconciledOriginalAmount;
        $correctAmount = round((float) $data['correct_amount'], 2);
        $pendingDifference = round($correctAmount - $originalAmount, 2);
        $submittedAmount = round((float) ($data['amount'] ?? 0), 2);
        $submittedDifference = array_key_exists('pending_difference', $data)
            ? round((float) $data['pending_difference'], 2)
            : $submittedAmount;
        $expectedAmount = round((float) data_get($evidence, 'expected_amount'), 2);

        if (abs($correctAmount - $expectedAmount) > 0.009) {
            throw ValidationException::withMessages([
                'correct_amount' => 'El importe correcto debe coincidir exactamente con el incentivo acreditado por las oportunidades firmadas.',
            ]);
        }
        if (abs($pendingDifference - $expectedAmount) > 0.009) {
            throw ValidationException::withMessages([
                'amount' => 'La diferencia económica no coincide con el importe de rapidez acreditado por las oportunidades firmadas.',
            ]);
        }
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

        $idempotencyKey = $this->idempotencyKey($data, $concept);
        $context = [
            'schema_version' => 3,
            'source' => 'manual_audited_adjustment',
            'operation_id' => trim((string) $data['operation_id']),
            'concept' => $concept,
            'idempotency_key' => $idempotencyKey,
            'beneficiary' => [
                'salesforce_id' => $this->canonicalSalesforceId((string) $data['beneficiary_salesforce_id']),
                'name' => $requestedBeneficiaryName,
            ],
            'vehicle_plate' => $this->normalizePlate($data['vehicle_plate'] ?? ''),
            'purchase_opportunity_id' => $this->canonicalSalesforceId((string) $data['purchase_opportunity_id']),
            'exit_opportunity_id' => $this->canonicalSalesforceId((string) $data['exit_opportunity_id']),
            'original_accrual_month' => $data['original_month'],
            'requested_application_month' => $requestedApplicationMonth,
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
            'evidence' => $evidence,
            'original_amount_reconciliation' => $originalAmountReconciliation,
            'verification_mode' => 'read_only_salesforce_evidence_and_definitive_snapshot_reconciliation',
            'workflow' => [],
        ];

        $existing = CommercialCommissionAdjustment::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();
        if ($existing !== null) {
            $this->assertSameEvidence($existing, $context, $pendingDifference);

            return $existing;
        }

        $legacy = CommercialCommissionAdjustment::query()
            ->where('original_month', $data['original_month'])
            ->get()
            ->filter(fn (CommercialCommissionAdjustment $adjustment): bool => $this->sameEconomicIdentity($adjustment, $context))
            ->first();
        if ($legacy !== null) {
            if ($legacy->idempotency_key !== null) {
                $this->assertSameEvidence($legacy, $context, $pendingDifference);

                return $legacy;
            }
            if (! $this->legacyEvidenceIsComplete($legacy)) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'Existe un ajuste histórico equivalente sin evidencia suficiente para resolver su idempotencia. Requiere revisión manual; no se crea otro registro.',
                ]);
            }
            $this->assertSameEvidence($legacy, $context, $pendingDifference);

            return $legacy;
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

    public function authorize(
        CommercialCommissionAdjustment $adjustment,
        ReportUser $actor,
        string $reason,
        string $reference,
    ): CommercialCommissionAdjustment {
        if (! in_array($actor->role, [ReportUser::ROLE_ADMIN, ReportUser::ROLE_DIRECTOR], true)) {
            throw ValidationException::withMessages(['authorization' => 'El perfil no puede autorizar regularizaciones económicas.']);
        }
        $reason = trim($reason);
        $reference = trim($reference);
        if (mb_strlen($reason) < 10 || $reference === '') {
            throw ValidationException::withMessages([
                'authorization' => 'El motivo y la referencia de autorización son obligatorios.',
            ]);
        }

        return DB::transaction(function () use ($adjustment, $actor, $reason, $reference): CommercialCommissionAdjustment {
            $locked = CommercialCommissionAdjustment::query()->lockForUpdate()->findOrFail($adjustment->id);
            if ($locked->status === 'authorized'
                && $locked->authorization_reference === $reference
                && $locked->authorization_reason === $reason) {
                return $locked->fresh();
            }
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Solo una regularización pendiente puede pasar a autorización.',
                ]);
            }

            $context = is_array($locked->source_context) ? $locked->source_context : [];
            $context['workflow'][] = [
                'action' => 'authorized',
                'at' => now()->toIso8601String(),
                'report_user_id' => $actor->id,
                'report_user_name' => $actor->name,
                'reference' => $reference,
            ];
            $locked->update([
                'status' => 'authorized',
                'authorized_by' => $actor->id,
                'authorized_at' => now(),
                'authorization_reason' => $reason,
                'authorization_reference' => $reference,
                'source_context' => $context,
            ]);

            return $locked->fresh();
        });
    }

    public function apply(
        CommercialCommissionAdjustment $adjustment,
        ReportUser $actor,
        string $reference,
    ): CommercialCommissionAdjustment {
        if ($actor->role !== ReportUser::ROLE_ADMIN) {
            throw ValidationException::withMessages(['application' => 'Solo Administración puede confirmar la aplicación externa de una regularización.']);
        }
        $reference = trim($reference);
        if ($reference === '') {
            throw ValidationException::withMessages(['application_reference' => 'La referencia de aplicación externa es obligatoria.']);
        }

        return DB::transaction(function () use ($adjustment, $actor, $reference): CommercialCommissionAdjustment {
            $locked = CommercialCommissionAdjustment::query()->lockForUpdate()->findOrFail($adjustment->id);
            if ($locked->status === 'applied' && $locked->application_reference === $reference) {
                return $locked->fresh();
            }
            if ($locked->status !== 'authorized') {
                throw ValidationException::withMessages([
                    'status' => 'Solo una regularización autorizada puede confirmarse como aplicada.',
                ]);
            }

            $context = is_array($locked->source_context) ? $locked->source_context : [];
            $context['workflow'][] = [
                'action' => 'applied_external_confirmation',
                'at' => now()->toIso8601String(),
                'report_user_id' => $actor->id,
                'report_user_name' => $actor->name,
                'reference' => $reference,
                'payment_not_executed_by_application' => true,
            ];
            $locked->update([
                'status' => 'applied',
                'applied_by' => $actor->id,
                'applied_at' => now(),
                'application_reference' => $reference,
                'source_context' => $context,
            ]);

            return $locked->fresh();
        });
    }

    /** @param array<string, mixed> $data */
    private function idempotencyKey(array $data, string $concept): string
    {
        return hash('sha256', implode('|', [
            $this->canonicalSalesforceId((string) $data['beneficiary_salesforce_id']),
            $concept,
            $this->normalizePlate($data['vehicle_plate'] ?? ''),
            $this->canonicalSalesforceId((string) $data['purchase_opportunity_id']),
            $this->canonicalSalesforceId((string) $data['exit_opportunity_id']),
            trim((string) $data['original_month']),
        ]));
    }

    /** @param array<string, mixed> $context */
    private function sameEconomicIdentity(CommercialCommissionAdjustment $existing, array $context): bool
    {
        $existingContext = is_array($existing->source_context) ? $existing->source_context : [];

        return $this->canonicalSalesforceId((string) data_get($existingContext, 'beneficiary.salesforce_id', ''))
                === $this->canonicalSalesforceId((string) data_get($context, 'beneficiary.salesforce_id', ''))
            && strtolower(trim((string) data_get($existingContext, 'concept', ''))) === strtolower(trim((string) data_get($context, 'concept', '')))
            && $this->canonicalSalesforceId((string) data_get($existingContext, 'purchase_opportunity_id', ''))
                === $this->canonicalSalesforceId((string) data_get($context, 'purchase_opportunity_id', ''))
            && $this->canonicalSalesforceId((string) data_get($existingContext, 'exit_opportunity_id', ''))
                === $this->canonicalSalesforceId((string) data_get($context, 'exit_opportunity_id', ''))
            && $this->normalizePlate(data_get($existingContext, 'vehicle_plate', ''))
                === $this->normalizePlate(data_get($context, 'vehicle_plate', ''));
    }

    private function legacyEvidenceIsComplete(CommercialCommissionAdjustment $adjustment): bool
    {
        $context = is_array($adjustment->source_context) ? $adjustment->source_context : [];

        return data_get($context, 'schema_version', 0) >= 1
            && data_get($context, 'beneficiary.salesforce_id') !== null
            && data_get($context, 'purchase_opportunity_id') !== null
            && data_get($context, 'exit_opportunity_id') !== null
            && data_get($context, 'vehicle_plate') !== null
            && data_get($context, 'original_accrual_month') !== null
            && is_array(data_get($context, 'evidence'))
            && data_get($context, 'evidence.purchase.salesforce_id') !== null
            && data_get($context, 'evidence.exit.salesforce_id') !== null
            && is_numeric(data_get($context, 'evidence.days_to_sale'))
            && is_numeric(data_get($context, 'evidence.expected_amount'));
    }

    /** @param array<string, mixed> $context */
    private function assertSameEvidence(CommercialCommissionAdjustment $existing, array $context, float $difference): void
    {
        $existingContext = is_array($existing->source_context) ? $existing->source_context : [];
        $sameEvidence = $this->sameEconomicIdentity($existing, $context)
            && abs((float) $existing->amount - $difference) < 0.005
            && $this->sameNumeric(data_get($existingContext, 'original_amount'), data_get($context, 'original_amount'))
            && $this->sameNumeric(data_get($existingContext, 'correct_amount'), data_get($context, 'correct_amount'))
            && data_get($existingContext, 'requested_application_month') === data_get($context, 'requested_application_month')
            && data_get($existingContext, 'effective_application_month') === data_get($context, 'effective_application_month')
            && data_get($existingContext, 'authorization_reference') === data_get($context, 'authorization_reference')
            && data_get($existingContext, 'responsible_actor.label') === data_get($context, 'responsible_actor.label')
            && data_get($existingContext, 'evidence.purchase.salesforce_id') === data_get($context, 'evidence.purchase.salesforce_id')
            && data_get($existingContext, 'evidence.exit.salesforce_id') === data_get($context, 'evidence.exit.salesforce_id')
            && $this->sameNumeric(data_get($existingContext, 'evidence.days_to_sale'), data_get($context, 'evidence.days_to_sale'))
            && $this->sameNumeric(data_get($existingContext, 'evidence.expected_amount'), data_get($context, 'evidence.expected_amount'));

        if (! $sameEvidence) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Ya existe un ajuste con esta identidad económica y evidencia, periodo o autorización incompatible.',
            ]);
        }
    }

    private function normalizePlate(mixed $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', (string) $value) ?? '');
    }

    private function normalizeName(string $value): string
    {
        return preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii($value)))) ?? '';
    }

    private function canonicalSalesforceId(string $value): string
    {
        $value = trim($value);

        return strlen($value) === 18 ? strtolower($value) : $value;
    }

    private function sameNumeric(mixed $left, mixed $right): bool
    {
        return is_numeric($left)
            && is_numeric($right)
            && abs((float) $left - (float) $right) < 0.005;
    }
}
