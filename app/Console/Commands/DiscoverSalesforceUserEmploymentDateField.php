<?php

namespace App\Console\Commands;

use App\Services\Reports\MonthlyCommercial\Sync\SalesforceUserEmploymentDateFieldResolver;
use Illuminate\Console\Command;

class DiscoverSalesforceUserEmploymentDateField extends Command
{
    protected $signature = 'commissions:discover-salesforce-user-employment-field';

    protected $description = 'Read-only discovery of employment date fields on Salesforce User';

    public function handle(SalesforceUserEmploymentDateFieldResolver $resolver): int
    {
        $result = $resolver->discover();
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        return ($result['status'] ?? null) === 'unavailable'
            ? self::FAILURE
            : self::SUCCESS;
    }
}
