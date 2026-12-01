<?php

namespace App\Services\Reports\Leads;

use App\Services\Reports\MonthlyOperationalPeriod;

/** Compatibility adapter for the Leads monthly dashboard period contract. */
final class MonthlyInterestProvisionalPeriod
{
    /** @return null|array{identifier:string,month_key:string,year:int,month:int,label:string,start:string,end:string,end_exclusive:string} */
    public static function forKey(mixed $key): ?array
    {
        return MonthlyOperationalPeriod::forIdentifier($key, MonthlyOperationalPeriod::LEADS);
    }

    public static function isEnabled(array $period): bool
    {
        return MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::LEADS, $period['month_key'] ?? null);
    }

    /** @return list<array{identifier:string,month_key:string,year:int,month:int,label:string,start:string,end:string,end_exclusive:string}> */
    public static function enabledPeriods(): array
    {
        return MonthlyOperationalPeriod::enabledPeriods(MonthlyOperationalPeriod::LEADS);
    }

    /** @return list<string> */
    public static function enabledKeys(): array
    {
        return MonthlyOperationalPeriod::enabledIdentifiers(MonthlyOperationalPeriod::LEADS);
    }
}
