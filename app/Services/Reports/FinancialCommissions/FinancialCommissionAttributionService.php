<?php

namespace App\Services\Reports\FinancialCommissions;

use App\Models\CommercialCommissionFinancialAttribution;
use App\Models\ReportUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinancialCommissionAttributionService
{
    public const SEGMENT_VN = 'vn';

    public const SEGMENT_VO = 'vo';

    /**
     * Returns the attribution active on one date.
     *
     * This method remains available for administrative diagnostics and keeps
     * the inclusive-start/exclusive-end semantics in one place.
     *
     * @return array{attributions: Collection<string, CommercialCommissionFinancialAttribution>, overlaps: array<int, string>, invalid: array<int, string>}
     */
    public function activeIndex(CarbonImmutable|string $date): array
    {
        $date = $date instanceof CarbonImmutable ? $date : CarbonImmutable::parse($date);
        $index = $this->periodIndex($date, $date->addDay());
        $attributions = collect($index['periods'])
            ->mapWithKeys(function (Collection $periods, string $key) use ($index, $date): array {
                $separator = strrpos($key, '|');
                if ($separator === false) {
                    return [];
                }

                $portfolioKey = substr($key, 0, $separator);
                $segment = substr($key, $separator + 1);
                if ($portfolioKey === '' || $segment === '') {
                    return [];
                }

                $attribution = $this->resolve($index, $portfolioKey, $segment, $date);

                return $attribution === null ? [] : [$key => $attribution];
            });

        return [
            'attributions' => $attributions,
            'overlaps' => $index['overlaps'],
            'invalid' => $index['invalid'],
        ];
    }

    /**
     * Loads every period that can affect a half-open report range in one
     * query. The caller resolves the exact operation date in memory, avoiding
     * an attribution query per opportunity.
     *
     * @return array{periods: Collection<string, Collection<int, CommercialCommissionFinancialAttribution>>, overlaps: array<int, string>, invalid: array<int, string>}
     */
    public function periodIndex(CarbonImmutable|string $from, CarbonImmutable|string $until): array
    {
        $from = $from instanceof CarbonImmutable ? $from->startOfDay() : CarbonImmutable::parse($from)->startOfDay();
        $until = $until instanceof CarbonImmutable ? $until->startOfDay() : CarbonImmutable::parse($until)->startOfDay();

        if (! $until->greaterThan($from)) {
            throw ValidationException::withMessages(['period' => 'El final exclusivo de la vigencia debe ser posterior al inicio.']);
        }

        $groups = CommercialCommissionFinancialAttribution::query()
            ->where('effective_from', '<', $until->toDateString())
            ->where(function ($query) use ($from): void {
                $query
                    ->whereNull('effective_until')
                    ->orWhere('effective_until', '>', $from->toDateString());
            })
            ->orderBy('portfolio_key')
            ->orderBy('segment')
            ->orderBy('effective_from')
            ->get()
            ->groupBy(fn (CommercialCommissionFinancialAttribution $attribution): string => $this->indexKey(
                $attribution->portfolio_key,
                $attribution->segment,
            ));

        $overlaps = $groups
            ->filter(fn (Collection $rows): bool => $this->hasOverlap($rows))
            ->keys()
            ->values()
            ->all();
        $invalid = $groups
            ->filter(fn (Collection $rows): bool => $rows->contains(
                fn (CommercialCommissionFinancialAttribution $period): bool => $period->effective_until !== null
                    && ! $period->effective_until->greaterThan($period->effective_from)
            ))
            ->keys()
            ->values()
            ->all();

        return [
            'periods' => $groups,
            'overlaps' => $overlaps,
            'invalid' => $invalid,
        ];
    }

    /**
     * Resolves one portfolio/segment at an operation date. A configuration
     * with an overlap or invalid interval fails closed instead of selecting an
     * arbitrary beneficiary.
     *
     * @param  array{periods: Collection<string, Collection<int, CommercialCommissionFinancialAttribution>>, overlaps: array<int, string>, invalid: array<int, string>}  $index
     */
    public function resolve(array $index, string $portfolioKey, string $segment, CarbonImmutable|string $date): ?CommercialCommissionFinancialAttribution
    {
        $key = $this->indexKey($portfolioKey, $segment);
        if (in_array($key, $index['overlaps'] ?? [], true) || in_array($key, $index['invalid'] ?? [], true)) {
            return null;
        }

        $date = $date instanceof CarbonImmutable ? $date->startOfDay() : CarbonImmutable::parse($date)->startOfDay();
        $matches = collect($index['periods'][$key] ?? [])
            ->filter(fn (CommercialCommissionFinancialAttribution $period): bool => $period->effective_from?->lessThanOrEqualTo($date)
                && ($period->effective_until === null || $period->effective_until->greaterThan($date)))
            ->values();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * Adds a new effective period and closes the currently active period, if
     * present. This is intentionally an application service rather than a
     * controller shortcut so future administrative actions remain atomic.
     */
    public function transition(
        string $portfolioKey,
        string $segment,
        CarbonImmutable|string $effectiveFrom,
        string $effectiveResponsibleKey,
        string $effectiveResponsibleLabel,
        string $reason,
        ?ReportUser $actor = null,
        ?string $originalResponsibleKey = null,
        ?string $originalResponsibleLabel = null,
        ?string $effectiveResponsibleEmail = null,
    ): CommercialCommissionFinancialAttribution {
        $portfolioKey = trim($portfolioKey);
        $segment = trim($segment);
        $effectiveResponsibleKey = trim($effectiveResponsibleKey);
        $effectiveResponsibleLabel = trim($effectiveResponsibleLabel);
        $effectiveResponsibleEmail = $effectiveResponsibleEmail === null ? null : trim($effectiveResponsibleEmail);
        $reason = trim($reason);
        $effectiveFrom = $effectiveFrom instanceof CarbonImmutable
            ? $effectiveFrom->startOfDay()
            : CarbonImmutable::parse($effectiveFrom)->startOfDay();

        if ($portfolioKey === '' || ! in_array($segment, [self::SEGMENT_VN, self::SEGMENT_VO], true)) {
            throw ValidationException::withMessages(['segment' => 'La cartera y el segmento financiero no son validos.']);
        }
        if ($effectiveResponsibleKey === '' || $effectiveResponsibleLabel === '') {
            throw ValidationException::withMessages(['responsible' => 'El beneficiario efectivo es obligatorio.']);
        }
        if ($effectiveResponsibleEmail !== null && filter_var($effectiveResponsibleEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['responsible_email' => 'El email del beneficiario efectivo no es valido.']);
        }
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => 'El motivo debe ser descriptivo.']);
        }

        try {
            return DB::transaction(function () use (
                $portfolioKey,
                $segment,
                $effectiveFrom,
                $effectiveResponsibleKey,
                $effectiveResponsibleLabel,
                $reason,
                $actor,
                $originalResponsibleKey,
                $originalResponsibleLabel,
                $effectiveResponsibleEmail,
            ): CommercialCommissionFinancialAttribution {
                $periods = CommercialCommissionFinancialAttribution::query()
                    ->where('portfolio_key', $portfolioKey)
                    ->where('segment', $segment)
                    ->lockForUpdate()
                    ->orderBy('effective_from')
                    ->get();

                if ($periods->isEmpty()) {
                    throw ValidationException::withMessages([
                        'portfolio_key' => 'No existe una configuración inicial para la cartera y segmento seleccionados.',
                    ]);
                }

                if ($periods->contains(fn (CommercialCommissionFinancialAttribution $period): bool => $period->effective_until !== null
                    && ! $period->effective_until->greaterThan($period->effective_from))) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'La configuración existente contiene un intervalo inválido y debe corregirse antes de cambiarla.',
                    ]);
                }

                if ($periods->contains(fn (CommercialCommissionFinancialAttribution $period): bool => $period->effective_from?->isSameDay($effectiveFrom))) {
                    throw ValidationException::withMessages(['effective_from' => 'Ya existe una atribucion con esa fecha de inicio.']);
                }

                $activeAtStart = $periods->filter(fn (CommercialCommissionFinancialAttribution $period): bool => $period->effective_from?->lessThanOrEqualTo($effectiveFrom)
                    && ($period->effective_until === null || $period->effective_until->greaterThan($effectiveFrom)));
                if ($activeAtStart->count() > 1) {
                    throw ValidationException::withMessages(['effective_from' => 'La configuración existente ya contiene vigencias solapadas.']);
                }

                $current = $periods
                    ->filter(fn (CommercialCommissionFinancialAttribution $period): bool => $period->effective_from?->lessThanOrEqualTo($effectiveFrom)
                        && ($period->effective_until === null || $period->effective_until->greaterThan($effectiveFrom)))
                    ->sortByDesc('effective_from')
                    ->first();

                if ($current !== null) {
                    $current->update([
                        'effective_until' => $effectiveFrom->toDateString(),
                        'updated_by' => $actor?->id,
                    ]);
                }

                $futureOverlap = $periods->first(function (CommercialCommissionFinancialAttribution $period) use ($effectiveFrom): bool {
                    return $period->effective_from?->greaterThan($effectiveFrom)
                        && ($period->effective_until === null || $period->effective_until->greaterThan($effectiveFrom));
                });
                if ($futureOverlap !== null) {
                    throw ValidationException::withMessages(['effective_from' => 'La vigencia se solapa con una atribucion futura existente.']);
                }

                $preservedOriginalResponsibleKey = $originalResponsibleKey ?? $current?->original_responsible_key;
                $preservedOriginalResponsibleLabel = $originalResponsibleLabel ?? $current?->original_responsible_label;

                return CommercialCommissionFinancialAttribution::query()->create([
                    'portfolio_key' => $portfolioKey,
                    'segment' => $segment,
                    'original_responsible_key' => $preservedOriginalResponsibleKey,
                    'original_responsible_label' => $preservedOriginalResponsibleLabel,
                    'effective_responsible_key' => $effectiveResponsibleKey,
                    'effective_responsible_label' => $effectiveResponsibleLabel,
                    'effective_responsible_email' => $effectiveResponsibleEmail,
                    'effective_from' => $effectiveFrom->toDateString(),
                    'effective_until' => null,
                    'reason' => $reason,
                    'created_by' => $actor?->id,
                    'updated_by' => null,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'effective_from' => 'Otra transición para esa cartera y fecha se ha confirmado primero. Reintenta con la configuración actualizada.',
            ]);
        }
    }

    private function indexKey(string $portfolioKey, string $segment): string
    {
        return trim($portfolioKey).'|'.trim($segment);
    }

    /** @param Collection<int, CommercialCommissionFinancialAttribution> $periods */
    private function hasOverlap(Collection $periods): bool
    {
        $validPeriods = $periods
            ->filter(fn (CommercialCommissionFinancialAttribution $period): bool => $period->effective_until === null
                || $period->effective_until->greaterThan($period->effective_from))
            ->sortBy('effective_from')
            ->values();

        $previousEnd = null;
        $openEnded = false;
        foreach ($validPeriods as $period) {
            if ($openEnded || ($previousEnd !== null && $period->effective_from?->lessThan($previousEnd))) {
                return true;
            }

            if ($period->effective_until === null) {
                $openEnded = true;

                continue;
            }

            if (! $openEnded && ($previousEnd === null || $period->effective_until->greaterThan($previousEnd))) {
                $previousEnd = $period->effective_until;
            }
        }

        return false;
    }
}
