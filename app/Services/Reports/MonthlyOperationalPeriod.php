<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Shared, fail-closed contract for provisional monthly report periods.
 *
 * A valid calendar month is not necessarily enabled and an enabled month is
 * not necessarily available: callers must still validate their local,
 * versioned evidence before serving or activating it.
 */
final class MonthlyOperationalPeriod
{
    public const LEADS = 'leads';

    public const CAMPAIGNS = 'campaigns';

    private const MINIMUM_MONTH = '2026-10';

    private const CURRENT_MONTH_TOKEN = 'current';

    /** @var array<string, array{months:string, legacy_flags:string}> */
    private const DOMAINS = [
        self::LEADS => [
            'months' => 'salesforce.interest_provisional_enabled_months',
            'legacy_flags' => 'salesforce.interest_provisional_legacy_month_flags',
        ],
        self::CAMPAIGNS => [
            'months' => 'campaign_operational.enabled_months',
            'legacy_flags' => 'campaign_operational.legacy_month_flags',
        ],
    ];

    /** @return array{identifier:string,month_key:string,year:int,month:int,label:string,start:string,end:string,end_exclusive:string}|null */
    public static function forIdentifier(mixed $identifier, ?string $domain = null): ?array
    {
        if (! is_string($identifier)) {
            return null;
        }

        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        $aliases = self::aliases();
        $monthKey = $aliases[$identifier] ?? $identifier;
        $period = self::forMonth($monthKey, $domain);

        if ($period === null) {
            return null;
        }

        return [...$period, 'identifier' => $identifier];
    }

    /** @return array{identifier:string,month_key:string,year:int,month:int,label:string,start:string,end:string,end_exclusive:string}|null */
    public static function forMonth(mixed $month, ?string $domain = null): ?array
    {
        if ($domain !== null) {
            self::assertDomain($domain);
        }

        if (! is_string($month) || preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/D', trim($month)) !== 1) {
            return null;
        }

        $month = trim($month);
        if ($month < self::MINIMUM_MONTH) {
            return null;
        }

        [$year, $monthNumber] = array_map('intval', explode('-', $month));
        $start = CarbonImmutable::create($year, $monthNumber, 1, 0, 0, 0, 'Europe/Madrid');

        return [
            'identifier' => $month,
            'month_key' => $month,
            'year' => $year,
            'month' => $monthNumber,
            'label' => mb_convert_case($start->locale('es')->translatedFormat('F Y'), MB_CASE_TITLE, 'UTF-8'),
            'start' => $start->toDateString(),
            'end' => $start->endOfMonth()->toDateString(),
            'end_exclusive' => $start->addMonth()->toDateString(),
        ];
    }

    public static function isEnabled(string $domain, mixed $identifier): bool
    {
        $period = self::forIdentifier($identifier, $domain);
        if ($period === null) {
            return false;
        }

        $month = $period['month_key'];
        if (in_array($month, self::configuredMonths($domain), true)) {
            return true;
        }

        foreach (self::legacyFlags($domain) as $legacyMonth => $configKey) {
            if ($legacyMonth === $month && config($configKey) === true) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> Canonical YYYY-MM keys only. */
    public static function enabledMonths(string $domain): array
    {
        self::assertDomain($domain);
        $months = self::configuredMonths($domain);

        foreach (self::legacyFlags($domain) as $month => $configKey) {
            if (config($configKey) === true) {
                $months[] = $month;
            }
        }

        $months = array_values(array_unique($months));
        sort($months);

        return $months;
    }

    /** @return list<string> */
    public static function enabledIdentifiers(string $domain): array
    {
        return array_map(
            fn (string $month): string => self::preferredIdentifier($domain, $month),
            self::enabledMonths($domain),
        );
    }

    /** @return list<array{identifier:string,month_key:string,year:int,month:int,label:string,start:string,end:string,end_exclusive:string}> */
    public static function enabledPeriods(string $domain): array
    {
        return array_values(array_filter(array_map(
            fn (string $identifier): ?array => self::forIdentifier($identifier, $domain),
            self::enabledIdentifiers($domain),
        )));
    }

    /** @return array<string,string> */
    public static function aliases(): array
    {
        $aliases = config('monthly_operational.aliases', []);
        if (! is_array($aliases)) {
            return [];
        }

        return array_filter($aliases, static fn (mixed $month, mixed $alias): bool => is_string($alias)
            && is_string($month) && self::forMonth($month) !== null, ARRAY_FILTER_USE_BOTH);
    }

    public static function resemblesIdentifier(mixed $identifier): bool
    {
        return is_string($identifier)
            && preg_match('/\A(?:\d{4}[-_]\d{2}|[a-z]+_\d{4})\z/i', trim($identifier)) === 1;
    }

    public static function minimumMonth(): string
    {
        return self::MINIMUM_MONTH;
    }

    /** @return list<string> */
    private static function configuredMonths(string $domain): array
    {
        self::assertDomain($domain);
        $raw = config(self::DOMAINS[$domain]['months'], []);
        $raw = is_array($raw) ? $raw : [$raw];
        $months = [];
        foreach ($raw as $candidate) {
            $candidate = is_string($candidate) ? trim($candidate) : $candidate;
            $period = $candidate === self::CURRENT_MONTH_TOKEN
                ? self::forMonth(CarbonImmutable::now('Europe/Madrid')->format('Y-m'))
                : self::forMonth($candidate);
            if ($period !== null) {
                $months[] = $period['month_key'];
            }
        }

        return array_values(array_unique($months));
    }

    /** @return array<string,string> */
    private static function legacyFlags(string $domain): array
    {
        self::assertDomain($domain);
        $flags = config(self::DOMAINS[$domain]['legacy_flags'], []);

        return is_array($flags) ? array_filter($flags, static fn (mixed $configKey, mixed $month): bool => is_string($month)
            && is_string($configKey) && self::forMonth($month) !== null, ARRAY_FILTER_USE_BOTH) : [];
    }

    private static function preferredIdentifier(string $domain, string $month): string
    {
        if ($domain === self::LEADS) {
            foreach (self::aliases() as $alias => $aliasMonth) {
                if ($aliasMonth === $month) {
                    $legacyFlag = self::legacyFlags($domain)[$month] ?? null;
                    if ($legacyFlag !== null && config($legacyFlag) === true) {
                        return $alias;
                    }
                }
            }
        }

        return $month;
    }

    private static function assertDomain(string $domain): void
    {
        if (! array_key_exists($domain, self::DOMAINS)) {
            throw new InvalidArgumentException('Unknown monthly operational period domain.');
        }
    }
}
