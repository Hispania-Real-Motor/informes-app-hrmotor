<?php

namespace App\Services\Reports\FinancialCommissions;

use Illuminate\Support\Str;

/**
 * Resolves the financial vehicle contract from the Salesforce evidence already
 * present in an Opportunity payload. It deliberately accepts only exact
 * normalized picklist values; unsupported values remain pending.
 */
class FinancialVehicleClassificationResolver
{
    public const SEGMENT_VN = 'vn';

    public const SEGMENT_VO = 'vo';

    public const STATUS_FINANCED = 'financed';

    public const STATUS_NOT_FINANCED = 'not_financed';

    public const REASON_VN_NUEVO = 'vn_nuevo';

    public const REASON_VO_OCASION = 'vo_ocasion';

    public const REASON_VO_SEMINUEVO = 'vo_seminuevo';

    public const REASON_VO_EMPTY_FAMILY = 'vo_empty_family_normalized';

    public const REASON_PENDING_FAMILY = 'pending_family';

    public const REASON_NO_VEHICLE = 'no_vehicle';

    private const RELATION_KEY = 'OPP_BUS_Vehiculo_de_interes__r';

    private const VEHICLE_ID_KEY = 'OPP_BUS_Vehiculo_de_interes__c';

    private const FAMILY_KEY = 'Family';

    /**
     * @return array{segment: ?string, reason: string, relation_state: string, family_present: bool, family_raw: mixed, family_normalized: ?string}
     */
    public function evidence(mixed $payload): array
    {
        $record = is_array($payload) ? $payload : [];
        $hasVehicleId = $this->hasValue($record[self::VEHICLE_ID_KEY] ?? null);
        $relation = $record[self::RELATION_KEY] ?? null;

        if (! is_array($relation) || $relation === []) {
            return $this->pendingEvidence(
                $hasVehicleId ? 'relation_inaccessible' : 'no_vehicle',
                $hasVehicleId ? self::REASON_PENDING_FAMILY : self::REASON_NO_VEHICLE,
            );
        }

        if (! array_key_exists(self::FAMILY_KEY, $relation)) {
            return $this->pendingEvidence('family_not_retrieved', self::REASON_PENDING_FAMILY);
        }

        $family = $relation[self::FAMILY_KEY];
        $familyNormalized = is_string($family)
            ? Str::of($family)->lower()->trim()->toString()
            : null;

        if ($family === null || (is_string($family) && $familyNormalized === '')) {
            $retrievedRelation = $hasVehicleId || $this->relationHasVehicleEvidence($relation);
            $relationRequirementSatisfied = ! (bool) config(
                'commercial_commissions.financial_vehicle_classification.empty_family_requires_retrieved_relation',
                true,
            ) || $retrievedRelation;

            if ((bool) config('commercial_commissions.financial_vehicle_classification.empty_family_maps_to_vo', false)
                && $relationRequirementSatisfied) {
                return [
                    'segment' => self::SEGMENT_VO,
                    'reason' => self::REASON_VO_EMPTY_FAMILY,
                    'relation_state' => 'retrieved',
                    'family_present' => true,
                    'family_raw' => $family,
                    'family_normalized' => '',
                ];
            }

            return $this->pendingEvidence(
                $hasVehicleId ? 'family_empty' : 'no_vehicle',
                $hasVehicleId ? self::REASON_PENDING_FAMILY : self::REASON_NO_VEHICLE,
                true,
                $family,
                '',
            );
        }

        if (! is_string($family) || $familyNormalized === null || $familyNormalized === '') {
            return $this->pendingEvidence('family_invalid', self::REASON_PENDING_FAMILY, true, $family);
        }

        foreach ([self::SEGMENT_VN, self::SEGMENT_VO] as $segment) {
            $values = collect(config("commercial_commissions.financial_vehicle_classification.product_family_values.{$segment}", []))
                ->filter(fn (mixed $value): bool => is_string($value) && trim($value) !== '')
                ->map(fn (string $value): string => Str::of($value)->lower()->trim()->toString())
                ->values()
                ->all();

            if (! in_array($familyNormalized, $values, true)) {
                continue;
            }

            return [
                'segment' => $segment,
                'reason' => match ([$segment, $familyNormalized]) {
                    [self::SEGMENT_VN, 'nuevo'] => self::REASON_VN_NUEVO,
                    [self::SEGMENT_VO, 'ocasión'] => self::REASON_VO_OCASION,
                    [self::SEGMENT_VO, 'seminuevo'] => self::REASON_VO_SEMINUEVO,
                    default => $segment === self::SEGMENT_VN ? self::REASON_VN_NUEVO : self::REASON_PENDING_FAMILY,
                },
                'relation_state' => 'retrieved',
                'family_present' => true,
                'family_raw' => $family,
                'family_normalized' => $familyNormalized,
            ];
        }

        return $this->pendingEvidence('family_unsupported', self::REASON_PENDING_FAMILY, true, $family, $familyNormalized);
    }

    public function segment(array $record): ?string
    {
        return $this->evidence($record)['segment'];
    }

    public function financingStatus(mixed $amount): ?string
    {
        if (! is_numeric($amount)) {
            return null;
        }

        $amount = (float) $amount;

        return $amount > 0
            ? self::STATUS_FINANCED
            : ($amount === 0.0 ? self::STATUS_NOT_FINANCED : null);
    }

    public function familyLabel(array $evidence): string
    {
        if (($evidence['family_present'] ?? false) !== true) {
            return '[ausente]';
        }

        $family = $evidence['family_raw'] ?? null;
        if ($family === null) {
            return '[null]';
        }

        if (is_string($family) && trim($family) === '') {
            return '[vacío]';
        }

        return trim((string) $family);
    }

    /**
     * @return array{segment: ?string, reason: string, relation_state: string, family_present: bool, family_raw: mixed, family_normalized: ?string}
     */
    private function pendingEvidence(
        string $relationState,
        string $reason,
        bool $familyPresent = false,
        mixed $family = null,
        ?string $familyNormalized = null,
    ): array {
        return [
            'segment' => null,
            'reason' => $reason,
            'relation_state' => $relationState,
            'family_present' => $familyPresent,
            'family_raw' => $family,
            'family_normalized' => $familyNormalized,
        ];
    }

    private function hasValue(mixed $value): bool
    {
        if (! is_scalar($value)) {
            return false;
        }

        return trim((string) $value) !== '';
    }

    private function relationHasVehicleEvidence(array $relation): bool
    {
        foreach ($relation as $key => $value) {
            if ($key === self::FAMILY_KEY || ! is_scalar($value)) {
                continue;
            }

            if (trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }
}
