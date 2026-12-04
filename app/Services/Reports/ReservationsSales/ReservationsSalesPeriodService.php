<?php

namespace App\Services\Reports\ReservationsSales;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

final class ReservationsSalesPeriodService
{
    public const TIMEZONE = 'Europe/Madrid';

    public const MINIMUM_MONTH = '2026-01';

    public const OCTOBER_2026_ALIAS = 'october_2026';

    public const LAST_30_DAYS = 'last_30_days';

    public const CURRENT_MONTH = 'current_month';

    public const PREVIOUS_MONTH = 'previous_month';

    public const CUSTOM = 'custom';

    /** @var list<string> */
    private const FIXED_PERIODS = [
        self::LAST_30_DAYS,
        self::CURRENT_MONTH,
        self::PREVIOUS_MONTH,
        self::CUSTOM,
    ];

    /**
     * @return list<array{
     *     identifier:string,
     *     month_key:string,
     *     year:int,
     *     month:int,
     *     label:string,
     *     start:CarbonImmutable,
     *     end:CarbonImmutable,
     *     datetime_start:CarbonImmutable,
     *     datetime_end:CarbonImmutable,
     *     timezone:string
     * }>
     */
    public function availablePeriods(?CarbonInterface $now = null): array
    {
        $currentMonth = $this->currentMonth($now);
        $minimumMonth = $this->monthStart(self::MINIMUM_MONTH);

        if ($currentMonth->lessThan($minimumMonth)) {
            return [];
        }

        $periods = [];
        for ($month = $currentMonth; $month->greaterThanOrEqualTo($minimumMonth); $month = $month->subMonthNoOverflow()) {
            $period = $this->forMonth($month->format('Y-m'), $currentMonth);
            if ($period !== null) {
                $periods[] = $period;
            }
        }

        return $periods;
    }

    /**
     * @return array{
     *     identifier:string,
     *     month_key:string,
     *     year:int,
     *     month:int,
     *     label:string,
     *     start:CarbonImmutable,
     *     end:CarbonImmutable,
     *     datetime_start:CarbonImmutable,
     *     datetime_end:CarbonImmutable,
     *     timezone:string
     * }|null
     */
    public function forIdentifier(mixed $identifier, ?CarbonInterface $now = null): ?array
    {
        if (! is_string($identifier)) {
            return null;
        }

        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        $month = $identifier === self::OCTOBER_2026_ALIAS ? '2026-10' : $identifier;
        $period = $this->forMonth($month, $this->currentMonth($now));

        if ($period === null) {
            return null;
        }

        return $period;
    }

    public function normalize(mixed $identifier, ?CarbonInterface $now = null, bool $strict = false): string
    {
        if (is_string($identifier)) {
            $identifier = trim($identifier);
        }

        if (is_string($identifier) && in_array($identifier, self::FIXED_PERIODS, true)) {
            return $identifier;
        }

        $period = $this->forIdentifier($identifier, $now);
        if ($period !== null) {
            return $period['identifier'];
        }

        if ($strict && $identifier !== null && $identifier !== '') {
            throw ValidationException::withMessages([
                'period' => 'El periodo mensual indicado no es válido, no está disponible o queda fuera del rango permitido.',
            ]);
        }

        return self::LAST_30_DAYS;
    }

    public function currentMonthKey(?CarbonInterface $now = null): string
    {
        return $this->currentMonth($now)->format('Y-m');
    }

    /**
     * @return array{
     *     identifier:string,
     *     month_key:string,
     *     year:int,
     *     month:int,
     *     label:string,
     *     start:CarbonImmutable,
     *     end:CarbonImmutable,
     *     datetime_start:CarbonImmutable,
     *     datetime_end:CarbonImmutable,
     *     timezone:string
     * }|null
     */
    private function forMonth(string $month, CarbonImmutable $currentMonth): ?array
    {
        if (preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/D', $month) !== 1
            || $month < self::MINIMUM_MONTH) {
            return null;
        }

        $start = $this->monthStart($month);
        if ($start->greaterThan($currentMonth)) {
            return null;
        }

        $end = $start->addMonthNoOverflow()->startOfMonth();

        return [
            'identifier' => $month === '2026-10' ? self::OCTOBER_2026_ALIAS : $month,
            'month_key' => $month,
            'year' => $start->year,
            'month' => $start->month,
            'label' => mb_convert_case($start->locale('es')->translatedFormat('F Y'), MB_CASE_TITLE, 'UTF-8'),
            'start' => $start,
            'end' => $end,
            'datetime_start' => $start->utc(),
            'datetime_end' => $end->utc(),
            'timezone' => self::TIMEZONE,
        ];
    }

    private function currentMonth(?CarbonInterface $now): CarbonImmutable
    {
        return ($now ? CarbonImmutable::instance($now) : CarbonImmutable::now(self::TIMEZONE))
            ->setTimezone(self::TIMEZONE)
            ->startOfMonth();
    }

    private function monthStart(string $month): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month, self::TIMEZONE)->startOfMonth();
    }
}
