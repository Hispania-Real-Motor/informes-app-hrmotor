<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\CommercialCommissionClosure;
use App\Models\SalesforceDelegationManagerHistory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DelegationManagerEvidenceService
{
    public const TYPE_MONTH_END = 'month_end';

    public const TYPE_FULL_MONTH = 'full_month';

    public const TYPE_PROVISIONAL_MONTH_END = 'provisional_month_end';

    public const SOURCE_AUTOMATIC_RECOVERY = 'automatic_recovery';

    public const CONTRACT_STORE_MANAGER_NOVEMBER_2026 = 'store-manager-2026-11';

    public const RECORDED_BY_PLACEHOLDER = 'REEMPLAZAR_POR_RESPONSABLE';

    private const SOURCES = ['salesforce_export', 'it_confirmation', 'direction_confirmation'];

    /**
     * Manager evidence is part of the commercial/delegation organization
     * scopes. Financials and both call-centre scopes have independent
     * closures and must not freeze this evidence workflow.
     *
     * @var array<int, string>
     */
    private const MANAGER_EVIDENCE_CLOSURE_SCOPES = [
        CommercialCommissionClosure::SCOPE_LEGACY,
        CommercialCommissionClosure::SCOPE_COMMERCIALS,
        CommercialCommissionClosure::SCOPE_DELEGATIONS,
        CommercialCommissionClosure::SCOPE_AREA_MANAGER,
    ];

    /** @var array<int, string> */
    private const MANAGER_EVIDENCE_PROTECTED_STATUSES = [
        CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
        CommercialCommissionClosure::STATUS_DEFINITIVE,
    ];

    public function __construct(private readonly CommercialCommissionFormulaConfigService $formulaConfig) {}

    /** @param array<string, mixed> $input */
    public function validate(array $input, ?array $catalogDelegationIds = null, ?array $protectedMonths = null): array
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', trim((string) ($input['month'] ?? '')));
        $delegationId = trim((string) ($input['delegation_id'] ?? ''));
        $managerId = trim((string) ($input['manager_id'] ?? ''));
        $delegationName = trim((string) ($input['delegation_name'] ?? ''));
        $managerName = trim((string) ($input['manager_name'] ?? ''));
        $source = trim((string) ($input['source'] ?? ''));
        $reference = trim((string) ($input['reference'] ?? ''));
        $recordedBy = trim((string) ($input['recorded_by'] ?? ''));
        $type = trim((string) ($input['evidence_type'] ?? self::TYPE_MONTH_END));

        $errors = [];
        if (! $month) {
            $errors[] = 'month debe usar Y-m';
        }
        if (! $this->validSalesforceId($delegationId)) {
            $errors[] = 'delegation_id no es un ID Salesforce valido';
        }
        if (! $this->validSalesforceUserId($managerId)) {
            $errors[] = 'manager_id no es un ID Salesforce valido';
        }
        if ($delegationName === '' || $managerName === '') {
            $errors[] = 'delegation_name y manager_name son obligatorios';
        }
        if (! in_array($source, self::SOURCES, true)) {
            $errors[] = 'source no esta permitido';
        }
        if (! in_array($type, [self::TYPE_MONTH_END, self::TYPE_FULL_MONTH, self::TYPE_PROVISIONAL_MONTH_END], true)) {
            $errors[] = 'evidence_type debe ser month_end, full_month o provisional_month_end';
        }
        if ($type === self::TYPE_PROVISIONAL_MONTH_END
            && $month instanceof CarbonImmutable
            && $month->format('Y-m') !== '2026-11') {
            $errors[] = 'provisional_month_end solo esta autorizado para 2026-11';
        }
        if ($reference === '' || mb_strlen($reference) > 255 || $recordedBy === '' || mb_strlen($recordedBy) > 255) {
            $errors[] = 'reference y recorded_by son obligatorios y no pueden superar 255 caracteres';
        }
        if (mb_strtoupper($recordedBy) === self::RECORDED_BY_PLACEHOLDER) {
            $errors[] = 'recorded_by debe sustituirse por la identidad real del operador antes de importar';
        }
        $catalogContainsDelegation = $catalogDelegationIds === null
            ? ! $this->validSalesforceId($delegationId)
                || ! Schema::hasTable('salesforce_delegation_manager_history')
                || SalesforceDelegationManagerHistory::query()->where('delegation_salesforce_id', $delegationId)->exists()
            : in_array($delegationId, $catalogDelegationIds, true);
        if ($this->validSalesforceId($delegationId) && ! $catalogContainsDelegation) {
            $errors[] = 'delegation_id no existe en el catalogo local observado; sincroniza delegaciones antes del backfill';
        }
        if ($month instanceof CarbonImmutable) {
            $protectedMonths ??= array_fill_keys(array_keys($this->protectedClosureScopes([$month])), true);
            if (isset($protectedMonths[$month->format('Y-m')])) {
                $errors[] = 'El periodo '.$month->format('Y-m').' esta protegido por un cierre definitivo o un candidato pendiente; debe reabrirse por el procedimiento autorizado antes de importar evidencia';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['evidence' => $errors]);
        }

        return [
            'delegation_id' => $delegationId,
            'delegation_name' => $delegationName,
            'manager_id' => $managerId,
            'manager_name' => $managerName,
            'month' => $month,
            'source' => $source,
            'reference' => $reference,
            'recorded_by' => $recordedBy,
            'evidence_type' => $type,
        ];
    }

    /**
     * Validate a CSV in batches so the importer does not perform one catalog
     * or closure query per row.
     *
     * @param  array<int, array<string, mixed>>  $inputs
     * @return array{validated: array<int, array<string, mixed>>, errors: array<int, array<int, string>>}
     */
    public function validateBatch(array $inputs): array
    {
        $delegationIds = collect($inputs)
            ->map(fn (array $input): string => trim((string) ($input['delegation_id'] ?? '')))
            ->filter(fn (string $id): bool => $this->validSalesforceId($id))
            ->unique()
            ->values();
        $catalogDelegationIds = null;
        if (Schema::hasTable('salesforce_delegation_manager_history')) {
            $catalogDelegationIds = SalesforceDelegationManagerHistory::query()
                ->whereIn('delegation_salesforce_id', $delegationIds->all())
                ->distinct()
                ->pluck('delegation_salesforce_id')
                ->map(fn (mixed $id): string => (string) $id)
                ->all();
        }
        $months = collect($inputs)
            ->map(fn (array $input): ?CarbonImmutable => CarbonImmutable::createFromFormat('!Y-m', trim((string) ($input['month'] ?? '')) ?: 'invalid'))
            ->filter(fn (mixed $month): bool => $month instanceof CarbonImmutable)
            ->values()
            ->all();
        $protectedMonths = array_fill_keys(array_keys($this->protectedClosureScopes($months)), true);
        $validated = [];
        $errors = [];

        foreach ($inputs as $index => $input) {
            try {
                $validated[$index] = $this->validate($input, $catalogDelegationIds, $protectedMonths);
            } catch (ValidationException $exception) {
                $errors[$index] = array_values($exception->errors()['evidence'] ?? ['Evidencia no valida.']);
            }
        }

        return ['validated' => $validated, 'errors' => $errors];
    }

    /**
     * Validate the fixed shape of the authorized November business contract.
     * The contract checks structure and safeguards only; it deliberately does
     * not contain any productive assignment or Salesforce identifier.
     *
     * @param  array<int, array<string, mixed>>  $validated
     */
    public function validateBusinessContract(array $validated, string $contract): void
    {
        if ($contract !== self::CONTRACT_STORE_MANAGER_NOVEMBER_2026) {
            throw ValidationException::withMessages(['evidence' => ['Contrato de importacion no reconocido.']]);
        }

        $rows = array_values($validated);
        $errors = [];
        $months = collect($rows)->map(fn (array $row): string => $row['month']->format('Y-m'))->unique()->values();
        $delegationIds = collect($rows)->pluck('delegation_id');
        $managerIds = collect($rows)->pluck('manager_id');
        $typeCounts = collect($rows)->countBy('evidence_type');

        if (count($rows) !== 34) {
            $errors[] = 'El contrato store-manager-2026-11 requiere exactamente 34 filas.';
        }
        if ($months->all() !== ['2026-11']) {
            $errors[] = 'El contrato store-manager-2026-11 solo admite el mes 2026-11.';
        }
        if ($delegationIds->unique()->count() !== $delegationIds->count()) {
            $errors[] = 'El contrato store-manager-2026-11 no admite delegaciones duplicadas.';
        }
        if ($managerIds->unique()->count() !== 26) {
            $errors[] = 'El contrato store-manager-2026-11 requiere 26 responsables Salesforce distintos.';
        }
        if (collect($rows)->contains(fn (array $row): bool => $row['source'] !== 'it_confirmation')) {
            $errors[] = 'El contrato store-manager-2026-11 requiere source=it_confirmation en todas las filas.';
        }
        if ((int) $typeCounts->get(self::TYPE_MONTH_END, 0) !== 30
            || (int) $typeCounts->get(self::TYPE_PROVISIONAL_MONTH_END, 0) !== 4
            || $typeCounts->except([self::TYPE_MONTH_END, self::TYPE_PROVISIONAL_MONTH_END])->isNotEmpty()) {
            $errors[] = 'El contrato store-manager-2026-11 requiere 30 month_end y 4 provisional_month_end.';
        }
        if (collect($rows)->contains(fn (array $row): bool => Str::of((string) $row['delegation_name'])->ascii()->lower()->contains('badajoz'))) {
            $errors[] = 'Badajoz queda fuera de este contrato y no debe modificarse.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['evidence' => $errors]);
        }
    }

    /**
     * Build a read-only import preview with the last known closing assignment.
     *
     * @param  array<int, array<string, mixed>>  $validated
     * @return array<int, array<string, mixed>>
     */
    public function preview(array $validated): array
    {
        if ($validated === [] || ! Schema::hasTable('salesforce_delegation_manager_history')) {
            return array_map(fn (array $row): array => [
                'delegation_name' => $row['delegation_name'],
                'manager_id' => $row['manager_id'],
                'manager_name' => $row['manager_name'],
                'evidence_type' => $row['evidence_type'],
                'previous_manager_id' => null,
                'previous_manager_name' => null,
                'change' => 'new_assignment',
                'conflict' => false,
            ], array_values($validated));
        }

        $delegationIds = collect($validated)->pluck('delegation_id')->unique()->values();
        $history = SalesforceDelegationManagerHistory::query()
            ->whereIn('delegation_salesforce_id', $delegationIds->all())
            ->get();

        return array_map(function (array $row) use ($history): array {
            /** @var CarbonImmutable $month */
            $month = $row['month'];
            $closingInstant = $month->addMonth()->subSecond();
            $candidates = $history
                ->filter(fn (SalesforceDelegationManagerHistory $existing): bool => (string) $existing->delegation_salesforce_id === (string) $row['delegation_id']
                    && $existing->coverage_from !== null
                    && $existing->coverage_from->lt($month->addMonth())
                    && ($existing->coverage_to === null || $existing->coverage_to->gt($month))
                    && filled($existing->manager_salesforce_user_id)
                    && $existing->coverage_from->lte($closingInstant)
                    && ($existing->coverage_to === null || $existing->coverage_to->gt($closingInstant)))
                ->sortByDesc('effective_at')
                ->values();
            $managerIds = $candidates->pluck('manager_salesforce_user_id')->unique()->values();
            $previous = $candidates->first();
            $change = $managerIds->count() > 1
                ? 'conflict'
                : ($previous === null
                    ? 'new_assignment'
                    : ((string) $previous->manager_salesforce_user_id === (string) $row['manager_id'] ? 'unchanged' : 'substitution'));

            return [
                'delegation_name' => $row['delegation_name'],
                'manager_id' => $row['manager_id'],
                'manager_name' => $row['manager_name'],
                'evidence_type' => $row['evidence_type'],
                'previous_manager_id' => $previous?->manager_salesforce_user_id,
                'previous_manager_name' => $previous?->manager_name,
                'change' => $change,
                'conflict' => $change === 'conflict',
            ];
        }, array_values($validated));
    }

    /** @param array<string, mixed> $validated */
    public function record(array $validated): SalesforceDelegationManagerHistory
    {
        /** @var CarbonImmutable $month */
        $month = $validated['month'];
        $this->assertWritableMonths([$month], true);

        return $this->persist($validated);
    }

    /**
     * Record an explicit return to the Salesforce/automatic resolver without
     * deleting the preceding manual decision. The nullable manager ID is an
     * audit marker consumed by DelegationManagerHistoryResolver; the next
     * automatic observation remains the source of the operational result.
     *
     * @param  array<string, mixed>  $input
     */
    public function recordAutomaticRecovery(array $input): SalesforceDelegationManagerHistory
    {
        $delegationId = trim((string) ($input['delegation_id'] ?? ''));
        $delegationName = trim((string) ($input['delegation_name'] ?? ''));
        $reference = trim((string) ($input['reference'] ?? ''));
        $recordedBy = trim((string) ($input['recorded_by'] ?? ''));
        $month = $input['month'] ?? null;
        $month = $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();

        $errors = [];
        if (! $this->validSalesforceId($delegationId)) {
            $errors[] = 'delegation_id no tiene un formato Salesforce valido';
        }
        if ($delegationName === '') {
            $errors[] = 'delegation_name es obligatorio';
        }
        if ($reference === '' || mb_strlen($reference) > 255) {
            $errors[] = 'reference es obligatorio y no puede superar 255 caracteres';
        }
        if ($recordedBy === '' || mb_strlen($recordedBy) > 255) {
            $errors[] = 'recorded_by es obligatorio y no puede superar 255 caracteres';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['evidence' => $errors]);
        }

        $this->assertWritableMonths([$month], true);
        $monthKey = $month->format('Y-m');

        return SalesforceDelegationManagerHistory::query()->updateOrCreate(
            ['source_key' => 'automatic-recovery:'.$delegationId.':'.$monthKey],
            [
                'delegation_salesforce_id' => $delegationId,
                'delegation_name' => $delegationName,
                'delegation_key' => $this->formulaConfig->delegationKey($delegationName),
                'manager_salesforce_user_id' => null,
                'manager_name' => null,
                'effective_at' => $month->addMonth()->startOfMonth()->subSecond(),
                'coverage_from' => $month->startOfMonth(),
                'coverage_to' => $month->addMonth()->startOfMonth(),
                'observed_at' => now(),
                'source' => self::SOURCE_AUTOMATIC_RECOVERY,
                'evidence_reference' => $reference,
                'recorded_by' => $recordedBy,
                'history_verified' => false,
            ],
        );
    }

    /**
     * Persist a previously validated batch after checking all protected
     * periods once inside the caller's transaction.
     *
     * @param  array<int, array<string, mixed>>  $validated
     * @return array<int, SalesforceDelegationManagerHistory>
     */
    public function recordBatch(array $validated): array
    {
        $months = collect($validated)
            ->map(fn (array $row): CarbonImmutable => $row['month'])
            ->unique(fn (CarbonImmutable $month): string => $month->format('Y-m'))
            ->values()
            ->all();
        $this->assertWritableMonths($months, true);

        return array_map(fn (array $row): SalesforceDelegationManagerHistory => $this->persist($row), array_values($validated));
    }

    /** @param array<string, mixed> $validated */
    private function persist(array $validated): SalesforceDelegationManagerHistory
    {
        /** @var CarbonImmutable $month */
        $month = $validated['month'];
        $fullMonth = $validated['evidence_type'] === self::TYPE_FULL_MONTH;
        $coverageFrom = $fullMonth ? $month->startOfMonth() : $month->addMonth()->startOfMonth()->subSecond();
        $coverageTo = $month->addMonth()->startOfMonth();
        $prefix = match ($validated['evidence_type']) {
            self::TYPE_FULL_MONTH => 'confirmed-full',
            self::TYPE_PROVISIONAL_MONTH_END => 'provisional-close',
            default => 'confirmed-close',
        };

        return SalesforceDelegationManagerHistory::query()->updateOrCreate(
            ['source_key' => $prefix.':'.$validated['delegation_id'].':'.$month->format('Y-m')],
            [
                'delegation_salesforce_id' => $validated['delegation_id'],
                'delegation_name' => $validated['delegation_name'],
                'delegation_key' => $this->formulaConfig->delegationKey($validated['delegation_name']),
                'manager_salesforce_user_id' => $validated['manager_id'],
                'manager_name' => $validated['manager_name'],
                'effective_at' => $coverageFrom,
                'coverage_from' => $coverageFrom,
                'coverage_to' => $coverageTo,
                'observed_at' => now(),
                'source' => $validated['source'],
                'evidence_reference' => $validated['reference'],
                'recorded_by' => $validated['recorded_by'],
                'history_verified' => $fullMonth,
            ],
        );
    }

    /** @param array<int, CarbonImmutable> $months */
    private function assertWritableMonths(array $months, bool $lock): void
    {
        $scopes = $this->protectedClosureScopes($months, $lock);
        if ($scopes === []) {
            return;
        }

        $periods = collect($scopes)
            ->map(fn (array $values, string $month): string => $month.' ('.implode(', ', $values).')')
            ->implode('; ');
        throw ValidationException::withMessages([
            'evidence' => ['El periodo '.$periods.' esta protegido por un cierre definitivo o un candidato pendiente; debe reabrirse por el procedimiento autorizado antes de importar evidencia.'],
        ]);
    }

    /**
     * @param  array<int, CarbonImmutable>  $months
     * @return array<string, array<int, string>>
     */
    private function protectedClosureScopes(array $months, bool $lock = false): array
    {
        if ($months === [] || ! Schema::hasTable('commercial_commission_closures')) {
            return [];
        }

        $monthKeys = collect($months)->map(fn (CarbonImmutable $month): string => $month->format('Y-m'))->unique()->values();
        $query = CommercialCommissionClosure::query()
            ->whereIn('month', $monthKeys->all())
            ->whereIn('closure_scope', self::MANAGER_EVIDENCE_CLOSURE_SCOPES)
            ->whereIn('status', self::MANAGER_EVIDENCE_PROTECTED_STATUSES);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get(['month', 'closure_scope'])
            ->groupBy('month')
            ->map(fn (Collection $rows): array => $rows->pluck('closure_scope')->filter()->unique()->values()->all())
            ->all();
    }

    private function validSalesforceId(string $value): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9]{15}(?:[a-zA-Z0-9]{3})?$/', $value);
    }

    private function validSalesforceUserId(string $value): bool
    {
        return str_starts_with($value, '005') && $this->validSalesforceId($value);
    }
}
