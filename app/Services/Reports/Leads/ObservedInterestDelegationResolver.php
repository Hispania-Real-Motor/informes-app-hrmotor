<?php

namespace App\Services\Reports\Leads;

use App\Services\Reports\Calls\CallClassificationRules;
use Carbon\CarbonInterface;

/**
 * Resolves only operational Call/Contact Center ownership for Interest views.
 * It never changes the stored projection or claims a historical delegation.
 */
final class ObservedInterestDelegationResolver
{
    public function __construct(
        private readonly CallClassificationRules $rules,
    ) {}

    /** @return array{delegation:string,group:string,zone:string,team:string}|null */
    public function resolve(?string $salesforceId, ?string $ownerName, CarbonInterface|string $referenceDate): ?array
    {
        $ownerName = trim((string) $ownerName);
        if ($ownerName === '') {
            return null;
        }

        $team = $this->rules->forcedTeamForName($ownerName);
        if ($team === null && $this->rules->isCustomerServiceSpecialName($ownerName)) {
            $team = 'customer_service';
        }
        if (! in_array($team, ['customer_service', 'contact_center'], true)) {
            return null;
        }

        $label = $team === 'contact_center' ? 'Contact Center' : 'Call Center';

        return [
            'delegation' => $label,
            'group' => $label,
            'zone' => $label,
            'team' => $team,
        ];
    }

    /** @param array<string,string> $ownerLabels @return array<string,array{delegation:string,group:string,zone:string,team:string}> */
    public function resolveOwnerLabels(array $ownerLabels, CarbonInterface|string $referenceDate): array
    {
        $resolved = [];

        foreach ($ownerLabels as $ownerKey => $ownerName) {
            $assignment = $this->resolve(null, $ownerName, $referenceDate);
            if ($assignment !== null) {
                $resolved[(string) $ownerKey] = $assignment;
            }
        }

        return $resolved;
    }
}
