<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\CommercialCommissionClosure;
use App\Models\StoreManagerCommissionTarget;
use App\Models\StoreManagerCommissionTargetEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class StoreManagerCommissionTargetService
{
    public const SOURCE_TYPE_IMPORTED = 'imported';

    public const SOURCE_TYPE_INHERITED = 'inherited';

    public const SOURCE_TYPE_ADMIN = 'admin_override';

    public const SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE = 'admin_not_applicable';

    private const OCTOBER_REFERENCE_FILE = 'database/seeders/StoreManagerCommissionTargetsOctober2026.csv';

    private const OCTOBER_REFERENCE_LABEL = 'Detalle por tienda — OBJETIVOS OCTUBRE ULTIMOS(1).xlsx';

    private const MATERIALIZATION_START = '2026-10-01';

    private const EDITABLE_FROM = '2026-11-01';

    private const MAX_MATERIALIZATION_MONTHS = 120;

    /** @var array<int, string> */
    private const TARGET_CLOSURE_SCOPES = [
        CommercialCommissionClosure::SCOPE_DELEGATIONS,
        CommercialCommissionClosure::SCOPE_AREA_MANAGER,
    ];

    private const STORE_MANAGER_ZONES = [
        'Levante',
        'Norte',
        'Cataluña',
        'Sur',
        'Madrid',
    ];

    public function __construct(
        private readonly CommercialCommissionFormulaConfigService $formulaConfig,
    ) {}

    public function forMonth(CarbonImmutable|string $month): array
    {
        $key = $this->monthKey($month);
        if (! Schema::hasTable('store_manager_commission_targets')) {
            return [];
        }

        return $this->rowsForMonth($key)
            ->map(fn (StoreManagerCommissionTarget $target): array => $this->targetPayload($target))
            ->all();
    }

    /**
     * Materialize the sequential inheritance chain only when the selected
     * month is missing targets or has a partial set. Existing target values
     * always win; this method only inserts missing store keys.
     *
     * Definitive and pending delegation periods are read-only. They are not
     * completed automatically, so their snapshots remain the sole evidence.
     *
     * @return array<int, array<string, mixed>>
     */
    public function materializeForMonth(CarbonImmutable|string $month): array
    {
        $selected = $this->month($month);
        if (! Schema::hasTable('store_manager_commission_targets')
            || $selected->lt(CarbonImmutable::parse(self::MATERIALIZATION_START))) {
            return $this->forMonth($selected);
        }

        $selectedKey = $selected->format('Y-m');
        $existingRows = $this->rowsForMonth($selectedKey);
        if ($existingRows->isNotEmpty()) {
            $previousRows = $this->rowsForMonth($selected->subMonthNoOverflow()->format('Y-m'));
            $previousKeys = $previousRows->pluck('store_key')->all();
            $existingKeys = $existingRows->pluck('store_key')->all();
            $missingPreviousKeys = array_diff($previousKeys, $existingKeys);

            if ($previousRows->isEmpty()
                || ($missingPreviousKeys === [] && count($existingRows) >= count($previousRows))) {
                return $existingRows
                    ->map(fn (StoreManagerCommissionTarget $target): array => $this->targetPayload($target))
                    ->all();
            }
        }

        DB::transaction(function () use ($selected): void {
            $this->materializeChain($selected);
        });

        return $this->forMonth($selected);
    }

    /**
     * Update only changed monthly target values. The caller must pass only
     * the delivery and purchase values keyed by store_key; all identity,
     * zone and provenance fields come from the persisted rows.
     */
    public function updateForMonth(CarbonImmutable|string $month, array $values, int $reportUserId): int
    {
        $selected = $this->month($month);
        if (! $this->isEditableTargetMonth($selected)) {
            throw ValidationException::withMessages([
                'month' => 'Los objetivos originales de octubre de 2026 no se pueden modificar.',
            ]);
        }
        if (! Schema::hasTable('store_manager_commission_targets')) {
            throw ValidationException::withMessages([
                'targets' => 'No existe el esquema de objetivos de jefes de tienda.',
            ]);
        }

        return DB::transaction(function () use ($selected, $values, $reportUserId): int {
            $targets = $this->rowsForMonth($selected->format('Y-m'), true);
            if ($targets->isEmpty()) {
                throw ValidationException::withMessages([
                    'targets' => 'No hay objetivos materializados para el mes seleccionado.',
                ]);
            }

            $normalized = $this->normalizeEditableValues($values, $targets);
            $changes = $targets->filter(function (StoreManagerCommissionTarget $target) use ($normalized): bool {
                $incoming = $normalized[$target->store_key] ?? null;

                if ($incoming === null) {
                    return false;
                }

                foreach ($incoming['provided'] as $field) {
                    $current = $target->{$field};
                    if ($current === null || (int) $current !== $incoming[$field]) {
                        return true;
                    }
                }

                return false;
            });

            if ($changes->isEmpty()) {
                return 0;
            }

            if ($changes->contains(fn (StoreManagerCommissionTarget $target): bool => ($target->source_type ?? null) === self::SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE)) {
                throw ValidationException::withMessages([
                    'targets' => 'El objetivo transitorio no aplicable no puede convertirse en un objetivo económico desde este formulario.',
                ]);
            }

            $closure = $this->delegationClosure($selected->format('Y-m'), true);
            if ($closure?->status === CommercialCommissionClosure::STATUS_DEFINITIVE) {
                throw ValidationException::withMessages([
                    'month' => 'El bloque de '.$this->closureScopeLabel($closure).' es definitivo. Debe reabrirse antes de modificar objetivos.',
                ]);
            }
            if ($closure?->status === CommercialCommissionClosure::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages([
                    'month' => 'El candidato de '.$this->closureScopeLabel($closure).' está pendiente de aprobación. Debe prepararse de nuevo antes de modificar objetivos.',
                ]);
            }

            $operationId = (string) Str::uuid();
            $now = now();
            $updates = [];
            $events = [];
            foreach ($changes as $target) {
                $incoming = $normalized[$target->store_key];
                $before = [
                    'delivery_target' => $target->delivery_target === null ? null : (int) $target->delivery_target,
                    'purchase_target' => $target->purchase_target === null ? null : (int) $target->purchase_target,
                    'source_type' => $target->source_type ?: self::SOURCE_TYPE_IMPORTED,
                    'source_month' => $target->source_month,
                ];

                $sourceType = $this->targetSourceTypeForValues(
                    $selected,
                    (string) $target->store_key,
                    $incoming['delivery_target'],
                    $incoming['purchase_target'],
                    self::SOURCE_TYPE_ADMIN,
                );
                $updates[] = [
                    'month' => $target->month,
                    'zone' => $target->zone,
                    'store_key' => $target->store_key,
                    'store_name' => $target->store_name,
                    'delivery_target' => $incoming['delivery_target'],
                    'purchase_target' => $incoming['purchase_target'],
                    'source_sha256' => $target->source_sha256,
                    'source_label' => $target->source_label,
                    'source_type' => $sourceType,
                    'source_month' => null,
                    'created_at' => $target->created_at ?? $now,
                    'modified_by' => $reportUserId,
                    'updated_at' => $now,
                ];

                $events[] = [
                    'target_id' => $target->id,
                    'month' => $target->month,
                    'store_key' => $target->store_key,
                    'operation_id' => $operationId,
                    'event_type' => $sourceType,
                    'source_month' => null,
                    'report_user_id' => $reportUserId,
                    'before_delivery_target' => $before['delivery_target'],
                    'before_purchase_target' => $before['purchase_target'],
                    'after_delivery_target' => $incoming['delivery_target'],
                    'after_purchase_target' => $incoming['purchase_target'],
                    'metadata' => json_encode([
                        'before_source_type' => $before['source_type'],
                        'before_source_month' => $before['source_month'],
                        'after_source_type' => $sourceType,
                        'after_source_month' => null,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            StoreManagerCommissionTarget::query()->upsert(
                $updates,
                ['month', 'store_key'],
                ['delivery_target', 'purchase_target', 'source_type', 'source_month', 'modified_by', 'updated_at'],
            );

            if ($events !== []) {
                $this->recordEvents($events);
            }

            return $changes->count();
        });
    }

    /**
     * Add explicitly authorised Store Manager targets for a later month.
     *
     * A new physical store must never receive inferred objectives. The caller
     * has to provide the zone and both objectives, and the operation is
     * recorded as an administrative event. October remains immutable because
     * this method is available only from the editable period onwards.
     *
     * @param  array<int, array<string, mixed>>  $targets
     */
    public function addForMonth(CarbonImmutable|string $month, array $targets, int $reportUserId): int
    {
        $selected = $this->month($month);
        if ($targets === []) {
            return 0;
        }
        if (! $this->isEditableTargetMonth($selected)) {
            throw ValidationException::withMessages([
                'month' => 'Los objetivos originales de octubre de 2026 no se pueden modificar.',
            ]);
        }
        if (! Schema::hasTable('store_manager_commission_targets')) {
            throw ValidationException::withMessages([
                'targets' => 'No existe el esquema de objetivos de jefes de tienda.',
            ]);
        }

        return DB::transaction(function () use ($selected, $targets, $reportUserId): int {
            $monthKey = $selected->format('Y-m');
            $closure = $this->delegationClosure($monthKey, true);
            if ($closure?->status === CommercialCommissionClosure::STATUS_DEFINITIVE) {
                throw ValidationException::withMessages([
                    'month' => 'El bloque de '.$this->closureScopeLabel($closure).' es definitivo. Debe reabrirse antes de añadir una tienda.',
                ]);
            }
            if ($closure?->status === CommercialCommissionClosure::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages([
                    'month' => 'El candidato de '.$this->closureScopeLabel($closure).' está pendiente de aprobación. Debe prepararse de nuevo antes de añadir una tienda.',
                ]);
            }

            $existingKeys = StoreManagerCommissionTarget::query()
                ->where('month', $monthKey)
                ->lockForUpdate()
                ->pluck('store_key')
                ->map(fn (mixed $key): string => (string) $key)
                ->all();
            $seenKeys = array_fill_keys($existingKeys, true);
            $prepared = [];

            foreach ($targets as $target) {
                if (! is_array($target)) {
                    throw ValidationException::withMessages([
                        'new_targets' => 'Cada alta de tienda debe incluir una zona, un nombre y sus dos objetivos.',
                    ]);
                }

                $zone = trim((string) ($target['zone'] ?? ''));
                $storeName = trim((string) ($target['store_name'] ?? $target['store'] ?? ''));
                $deliveryTarget = $target['delivery_target'] ?? null;
                $purchaseTarget = $target['purchase_target'] ?? null;
                $physicalNameResolution = $this->resolvePhysicalStore(null, $storeName);
                $storeKey = $physicalNameResolution['store_key'] ?? $this->normalizeKey($storeName);

                if (! in_array($zone, self::STORE_MANAGER_ZONES, true)
                    || $storeName === ''
                    || $storeKey === ''
                    || ! $this->isNonNegativeInteger($deliveryTarget)
                    || ! $this->isNonNegativeInteger($purchaseTarget)) {
                    throw ValidationException::withMessages([
                        'new_targets' => 'Las altas deben tener una zona válida, un nombre y objetivos enteros no negativos.',
                    ]);
                }
                if ($physicalNameResolution['status'] === 'ambiguous') {
                    throw ValidationException::withMessages([
                        'new_targets' => 'La tienda '.$storeName.' tiene una identidad física ambigua y no puede autorizarse automáticamente.',
                    ]);
                }
                if (isset($seenKeys[$storeKey])) {
                    throw ValidationException::withMessages([
                        'new_targets' => 'La tienda '.$storeName.' ya está autorizada para el mes o aparece duplicada en la solicitud.',
                    ]);
                }

                $seenKeys[$storeKey] = true;
                $sourceType = $this->targetSourceTypeForValues(
                    $selected,
                    $storeKey,
                    (int) $deliveryTarget,
                    (int) $purchaseTarget,
                    self::SOURCE_TYPE_ADMIN,
                );
                $prepared[] = [
                    'zone' => $zone,
                    'store_key' => $storeKey,
                    'store_name' => $storeName,
                    'delivery_target' => (int) $deliveryTarget,
                    'purchase_target' => (int) $purchaseTarget,
                    'source_type' => $sourceType,
                ];
            }

            $operationId = (string) Str::uuid();
            $now = now();
            $sourceLabel = 'Alta administrativa de objetivos Store Manager';
            $sourceSha = hash('sha256', json_encode([
                'operation_id' => $operationId,
                'month' => $monthKey,
                'targets' => $prepared,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $rows = array_map(fn (array $target): array => [
                'month' => $monthKey,
                'zone' => $target['zone'],
                'store_key' => $target['store_key'],
                'store_name' => $target['store_name'],
                'delivery_target' => $target['delivery_target'],
                'purchase_target' => $target['purchase_target'],
                'source_sha256' => $sourceSha,
                'source_label' => $target['source_type'] === self::SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE
                    ? $sourceLabel.' — objetivo no aplicable transitorio'
                    : $sourceLabel,
                'source_type' => $target['source_type'],
                'source_month' => null,
                'imported_by' => $reportUserId,
                'modified_by' => $reportUserId,
                'created_at' => $now,
                'updated_at' => $now,
            ], $prepared);

            StoreManagerCommissionTarget::query()->insert($rows);
            $persisted = StoreManagerCommissionTarget::query()
                ->where('month', $monthKey)
                ->whereIn('store_key', array_column($prepared, 'store_key'))
                ->get()
                ->keyBy('store_key');
            $events = [];
            foreach ($prepared as $target) {
                $persistedTarget = $persisted->get($target['store_key']);
                if ($persistedTarget === null) {
                    continue;
                }

                $events[] = [
                    'target_id' => $persistedTarget->id,
                    'month' => $monthKey,
                    'store_key' => $target['store_key'],
                    'operation_id' => $operationId,
                    'event_type' => $target['source_type'],
                    'source_month' => null,
                    'report_user_id' => $reportUserId,
                    'before_delivery_target' => null,
                    'before_purchase_target' => null,
                    'after_delivery_target' => $target['delivery_target'],
                    'after_purchase_target' => $target['purchase_target'],
                    'metadata' => json_encode([
                        'source_type' => $target['source_type'],
                        'source_label' => $target['source_type'] === self::SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE
                            ? $sourceLabel.' — objetivo no aplicable transitorio'
                            : $sourceLabel,
                        'source_sha256' => $sourceSha,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if ($events !== []) {
                $this->recordEvents($events);
            }

            return count($prepared);
        });
    }

    public function isEditableTargetMonth(CarbonImmutable|string $month): bool
    {
        return $this->month($month)->greaterThanOrEqualTo(CarbonImmutable::parse(self::EDITABLE_FROM));
    }

    public function originLabel(?string $sourceType): string
    {
        return match ($sourceType) {
            self::SOURCE_TYPE_INHERITED => 'Herencia mensual',
            self::SOURCE_TYPE_ADMIN => 'Modificación administrativa',
            self::SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE => 'Administrativo — no aplicable (transitorio)',
            default => 'Importación inicial',
        };
    }

    public function normalizeKey(string $name): string
    {
        $key = $this->formulaConfig->delegationKey($name);

        return match ($key) {
            'a-coruna', 'acoruna' => 'a-coruna',
            'malaga-ortega' => 'malaga-ortega',
            'malaga-almacha' => 'malaga-almacha',
            'llica-de-vall' => 'llica-de-vall',
            default => $key,
        };
    }

    /**
     * Resolve source-side physical delegation evidence for Store Manager.
     * A confirmed Salesforce ID remains authoritative unless the accompanying
     * name unequivocally identifies another confirmed physical store. A
     * Salesforce-style ID that is not in the small confirmed catalogue can
     * use an unequivocal historical name only when the caller supplies the
     * authorized Store Manager target keys for the current month.
     *
     * @param  array<int, string>|null  $authorizedStoreKeys
     * @return array<string, mixed>
     */
    public function resolvePhysicalStore(?string $delegationId, ?string $delegationName, ?array $authorizedStoreKeys = null): array
    {
        $originalId = trim((string) $delegationId);
        $originalName = trim((string) $delegationName);
        $id = strtolower($originalId);
        $comparable = $this->physicalNameComparable($originalName);
        $identity = $this->formulaConfig->storeManagerDelegationIdentity($originalId, $originalName);
        $nameKey = $identity['name_store_key'] ?? null;
        $normalizedNameKey = $nameKey ?? $this->normalizeKey($originalName);
        $authorizedKeys = collect($authorizedStoreKeys ?? [])
            ->map(fn (mixed $key): string => $this->normalizeKey((string) $key))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $evidence = [
            'physical_delegation_id' => $originalId !== '' ? $originalId : null,
            'physical_delegation_name' => $originalName !== '' ? $originalName : null,
            'id_store_key' => null,
            'name_store_key' => $nameKey,
        ];

        if ($id !== '' && filled($identity['id_store_key'] ?? null)) {
            $idKey = (string) $identity['id_store_key'];
            if (($identity['status'] ?? null) === 'contradiction') {
                return [
                    ...$evidence,
                    'status' => 'contradiction',
                    'store_key' => null,
                    'matched_by' => null,
                    'reason' => sprintf(
                        'Contradicción física: el ID "%s" corresponde a "%s", pero el nombre "%s" corresponde inequívocamente a "%s". No se atribuye hasta resolver ambas evidencias.',
                        $originalId,
                        $idKey,
                        $originalName,
                        $nameKey,
                    ),
                    'id_store_key' => $idKey,
                ];
            }

            return [
                ...$evidence,
                'status' => 'matched',
                'store_key' => $idKey,
                'matched_by' => 'physical_delegation_id',
                'reason' => null,
                'id_store_key' => $idKey,
            ];
        }

        if ($comparable === '') {
            return [
                ...$evidence,
                'status' => 'missing',
                'store_key' => null,
                'matched_by' => null,
                'reason' => 'No hay nombre de delegación física verificable.',
            ];
        }
        if (($identity['status'] ?? null) === 'ambiguous') {
            return [
                ...$evidence,
                'status' => 'ambiguous',
                'store_key' => null,
                'matched_by' => null,
                'reason' => 'La grafía "'.$originalName.'" es ambigua y no se puede atribuir automáticamente.',
            ];
        }

        if ($id !== '' && ($nameKey !== null || $this->looksLikeSalesforcePhysicalId($id))) {
            if ($nameKey === null
                && $this->looksLikeSalesforcePhysicalId($id)
                && $normalizedNameKey !== ''
                && in_array($normalizedNameKey, $authorizedKeys, true)) {
                return [
                    ...$evidence,
                    'status' => 'matched',
                    'store_key' => $normalizedNameKey,
                    'matched_by' => 'authorized_historical_physical_name',
                    'reason' => null,
                    'name_store_key' => $normalizedNameKey,
                ];
            }

            return [
                ...$evidence,
                'status' => 'unknown',
                'store_key' => null,
                'matched_by' => null,
                'reason' => $nameKey !== null
                    ? sprintf(
                        'El ID físico "%s" no está confirmado; aunque el nombre "%s" coincide con "%s", no se atribuye por nombre sin una identidad física confirmada.',
                        $originalId,
                        $originalName,
                        $nameKey,
                    )
                    : sprintf('El ID físico "%s" no está confirmado y no se puede validar su correspondencia con el nombre "%s".', $originalId, $originalName),
            ];
        }

        $key = $nameKey ?? $this->normalizeKey($originalName);
        if ($key === '') {
            return [
                ...$evidence,
                'status' => 'unknown',
                'store_key' => null,
                'matched_by' => null,
                'reason' => 'La delegación física no tiene una clave normalizada verificable.',
            ];
        }

        return [
            ...$evidence,
            'status' => 'matched',
            'store_key' => $key,
            'matched_by' => 'physical_delegation_name',
            'reason' => null,
        ];
    }

    private function looksLikeSalesforcePhysicalId(string $id): bool
    {
        return preg_match('/^a00[a-z0-9]{12}(?:[a-z0-9]{3})?$/i', $id) === 1;
    }

    /**
     * Return the repository-controlled target reference for periods that have
     * an approved source file. The reference is intentionally independent from
     * the mutable target table used by the dashboard.
     *
     * @return array{month: string, source_sha256: string, source_label: string, targets: array<int, array<string, mixed>>, delivery_total: int, purchase_total: int}|null
     */
    public function approvedReferenceForMonth(CarbonImmutable|string $month): ?array
    {
        $key = $this->monthKey($month);
        if ($key !== '2026-10') {
            return null;
        }

        $path = base_path(self::OCTOBER_REFERENCE_FILE);
        if (! is_file($path)) {
            return null;
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            return null;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false || fgetcsv($handle) !== ['zone', 'store_name', 'delivery_target', 'purchase_target']) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            return null;
        }

        $targets = [];
        while (($row = fgetcsv($handle)) !== false) {
            if ($row === [null] || $row === []) {
                continue;
            }
            if (count($row) !== 4 || $row[0] === '' || $row[1] === '' || ! ctype_digit($row[2]) || ! ctype_digit($row[3])) {
                fclose($handle);

                return null;
            }

            [$zone, $storeName, $deliveryTarget, $purchaseTarget] = $row;
            $targets[] = [
                'zone' => $zone,
                'store_key' => $this->normalizeKey($storeName),
                'store_name' => $storeName,
                'target_deliveries' => (int) $deliveryTarget,
                'target_purchases' => (int) $purchaseTarget,
                'target_source' => [
                    'sha256' => hash('sha256', $contents),
                    'label' => self::OCTOBER_REFERENCE_LABEL,
                    'type' => self::SOURCE_TYPE_IMPORTED,
                    'source_month' => $key,
                ],
            ];
        }
        fclose($handle);

        return [
            'month' => $key,
            'source_sha256' => hash('sha256', $contents),
            'source_label' => self::OCTOBER_REFERENCE_LABEL,
            'targets' => $targets,
            'delivery_total' => array_sum(array_column($targets, 'target_deliveries')),
            'purchase_total' => array_sum(array_column($targets, 'target_purchases')),
        ];
    }

    private function materializeChain(CarbonImmutable $selected): void
    {
        $selectedKey = $selected->format('Y-m');
        $startKey = CarbonImmutable::parse(self::MATERIALIZATION_START)->format('Y-m');
        $rowsByMonth = StoreManagerCommissionTarget::query()
            ->whereBetween('month', [$startKey, $selectedKey])
            ->orderBy('month')
            ->orderBy('store_key')
            ->lockForUpdate()
            ->get()
            ->groupBy('month');

        if ($rowsByMonth->isEmpty()) {
            return;
        }

        $sourceMonth = (string) $rowsByMonth->keys()->sort()->first();
        $sourceRows = $rowsByMonth->get($sourceMonth, collect());
        $cursor = CarbonImmutable::createFromFormat('!Y-m', $sourceMonth)->addMonthNoOverflow()->startOfMonth();
        $operationId = $this->inheritanceOperationId($selectedKey);

        for ($attempt = 0; $attempt < self::MAX_MATERIALIZATION_MONTHS && $cursor->lessThanOrEqualTo($selected); $attempt++) {
            $monthKey = $cursor->format('Y-m');
            $currentRows = $rowsByMonth->get($monthKey, collect());
            $sourceByKey = $sourceRows->keyBy('store_key');
            $currentByKey = $currentRows->keyBy('store_key');
            $missing = $sourceByKey
                ->reject(fn (StoreManagerCommissionTarget $target): bool => $currentByKey->has($target->store_key))
                ->reject(fn (StoreManagerCommissionTarget $target): bool => ($target->source_type ?? null) === self::SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE);

            if (! $this->hasCompleteTargetValues($sourceRows) || ! $this->hasCompleteTargetValues($currentRows)) {
                break;
            }

            if ($missing->isNotEmpty()) {
                if ($this->isProtectedMonth($monthKey)) {
                    break;
                }

                $this->insertInheritedTargets($monthKey, $missing, $operationId);
                $currentRows = $this->rowsForMonth($monthKey, true);
                $rowsByMonth->put($monthKey, $currentRows);
            }

            if ($currentRows->isEmpty()) {
                break;
            }

            $sourceRows = $currentRows;
            $cursor = $cursor->addMonthNoOverflow()->startOfMonth();
        }
    }

    /** @param Collection<int, StoreManagerCommissionTarget> $missing */
    private function insertInheritedTargets(string $month, Collection $missing, string $operationId): void
    {
        $sourceMonth = $missing->first()?->month;
        if ($sourceMonth === null) {
            return;
        }

        $now = now();
        $rows = $missing->map(fn (StoreManagerCommissionTarget $source): array => [
            'month' => $month,
            'zone' => $source->zone,
            'store_key' => $source->store_key,
            'store_name' => $source->store_name,
            'delivery_target' => $source->delivery_target,
            'purchase_target' => $source->purchase_target,
            'source_sha256' => $source->source_sha256,
            'source_label' => $source->source_label,
            'source_type' => self::SOURCE_TYPE_INHERITED,
            'source_month' => $sourceMonth,
            'imported_by' => null,
            'modified_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->values()->all();

        StoreManagerCommissionTarget::query()->insertOrIgnore($rows);
        if (! Schema::hasTable('store_manager_commission_target_events')) {
            return;
        }

        $persisted = StoreManagerCommissionTarget::query()
            ->where('month', $month)
            ->whereIn('store_key', $missing->pluck('store_key')->all())
            ->get()
            ->keyBy('store_key');

        $events = [];
        foreach ($missing as $source) {
            $target = $persisted->get($source->store_key);
            if (! $target || (string) $target->source_month !== $sourceMonth) {
                continue;
            }

            $events[] = [
                'target_id' => $target->id,
                'month' => $month,
                'store_key' => $target->store_key,
                'operation_id' => $operationId,
                'event_type' => self::SOURCE_TYPE_INHERITED,
                'source_month' => $sourceMonth,
                'report_user_id' => null,
                'before_delivery_target' => null,
                'before_purchase_target' => null,
                'after_delivery_target' => (int) $target->delivery_target,
                'after_purchase_target' => (int) $target->purchase_target,
                'metadata' => json_encode([
                    'source_type' => self::SOURCE_TYPE_INHERITED,
                    'source_sha256' => $target->source_sha256,
                    'source_label' => $target->source_label,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($events !== []) {
            $this->recordEvents($events);
        }
    }

    /** @param array<string, mixed> $values */
    private function normalizeEditableValues(array $values, Collection $targets): array
    {
        $knownKeys = $targets->pluck('store_key')->map(fn (mixed $key): string => (string) $key)->values()->all();
        $incomingKeys = array_map('strval', array_keys($values));
        sort($knownKeys);
        sort($incomingKeys);

        if (array_diff($incomingKeys, $knownKeys) !== []) {
            throw ValidationException::withMessages([
                'targets' => 'La solicitud contiene una tienda no materializada del mes.',
            ]);
        }

        $targetsByKey = $targets->keyBy('store_key');

        return collect($values)->mapWithKeys(function (mixed $value, string $storeKey) use ($targetsByKey): array {
            if (! is_array($value)) {
                throw ValidationException::withMessages([
                    'targets' => 'Los objetivos de cada tienda deben enviarse como un objeto válido.',
                ]);
            }

            $target = $targetsByKey->get($storeKey);
            if ($target === null) {
                throw ValidationException::withMessages([
                    'targets' => 'La solicitud contiene una tienda no materializada del mes.',
                ]);
            }

            $provided = [];
            $normalized = [
                'delivery_target' => $target->delivery_target === null ? null : (int) $target->delivery_target,
                'purchase_target' => $target->purchase_target === null ? null : (int) $target->purchase_target,
            ];
            foreach (['delivery_target', 'purchase_target'] as $field) {
                if (! array_key_exists($field, $value) || $value[$field] === null || $value[$field] === '') {
                    continue;
                }
                if (! $this->isNonNegativeInteger($value[$field])) {
                    throw ValidationException::withMessages([
                        'targets' => 'Los objetivos de cada tienda deben ser enteros no negativos.',
                    ]);
                }

                $normalized[$field] = (int) $value[$field];
                $provided[] = $field;
            }

            return [$storeKey => [
                ...$normalized,
                'provided' => $provided,
            ]];
        })->all();
    }

    private function isNonNegativeInteger(mixed $value): bool
    {
        if (is_int($value)) {
            return $value >= 0;
        }

        return is_string($value) && preg_match('/^\d+$/D', $value) === 1;
    }

    /** @param Collection<int, StoreManagerCommissionTarget> $targets */
    private function hasCompleteTargetValues(Collection $targets): bool
    {
        return $targets->every(fn (StoreManagerCommissionTarget $target): bool => $target->delivery_target !== null
            && $target->purchase_target !== null
            && (int) $target->delivery_target >= 0
            && (int) $target->purchase_target >= 0
        );
    }

    /** @return Collection<int, StoreManagerCommissionTarget> */
    private function rowsForMonth(string $month, bool $lock = false): Collection
    {
        $query = StoreManagerCommissionTarget::query()
            ->where('month', $month)
            ->orderBy('store_name');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    /** @return array<string, mixed> */
    private function targetPayload(StoreManagerCommissionTarget $target): array
    {
        $sourceType = $target->source_type ?: self::SOURCE_TYPE_IMPORTED;
        $sourceMonth = $target->source_month ?: ($sourceType === self::SOURCE_TYPE_IMPORTED ? $target->month : null);

        return [
            'zone' => $target->zone,
            'store_key' => $target->store_key,
            'store_name' => $target->store_name,
            'target_deliveries' => $target->delivery_target,
            'target_purchases' => $target->purchase_target,
            'source_type' => $sourceType,
            'source_month' => $sourceMonth,
            'target_status' => $sourceType === self::SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE
                ? 'not_applicable'
                : 'configured',
            'origin_label' => $this->originLabel($sourceType),
            'target_source' => [
                'sha256' => $target->source_sha256,
                'label' => $target->source_label,
                'type' => $sourceType,
                'source_month' => $sourceMonth,
            ],
        ];
    }

    private function isProtectedMonth(string $month): bool
    {
        $closure = $this->delegationClosure($month, true);

        return in_array($closure?->status, [
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            CommercialCommissionClosure::STATUS_DEFINITIVE,
        ], true);
    }

    private function delegationClosure(string $month, bool $lock = false): ?CommercialCommissionClosure
    {
        if (! Schema::hasTable('commercial_commission_closures')) {
            return null;
        }

        $query = CommercialCommissionClosure::query()
            ->where('month', $month)
            ->whereIn('closure_scope', self::TARGET_CLOSURE_SCOPES);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function closureScopeLabel(?CommercialCommissionClosure $closure): string
    {
        return match ($closure?->closure_scope) {
            CommercialCommissionClosure::SCOPE_AREA_MANAGER => 'Área Manager',
            default => 'Delegaciones',
        };
    }

    /** @param array<int, array<string, mixed>> $events */
    private function recordEvents(array $events): void
    {
        StoreManagerCommissionTargetEvent::query()->insertOrIgnore($events);
    }

    private function targetSourceTypeForValues(
        CarbonImmutable $month,
        string $storeKey,
        mixed $deliveryTarget,
        mixed $purchaseTarget,
        string $default,
    ): string {
        if ($month->format('Y-m') === '2026-11'
            && $this->normalizeKey($storeKey) === 'malaga-santa-barbara'
            && $deliveryTarget !== null
            && $purchaseTarget !== null
            && (int) $deliveryTarget === 0
            && (int) $purchaseTarget === 0) {
            return self::SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE;
        }

        return $default;
    }

    private function inheritanceOperationId(string $month): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'store-manager-target-inheritance:'.$month)->toString();
    }

    private function month(CarbonImmutable|string $month): CarbonImmutable
    {
        return $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();
    }

    private function monthKey(CarbonImmutable|string $month): string
    {
        return $this->month($month)->format('Y-m');
    }

    private function physicalNameComparable(?string $value): string
    {
        $label = Str::of(trim((string) $value))
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->trim()
            ->toString();

        return preg_replace('/^hr motor\s+/D', '', $label) ?? $label;
    }
}
