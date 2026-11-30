<?php

namespace App\Services\Reports\Leads;

use App\Models\SalesforceUser;
use App\Services\Reports\ContactCenterCommissions\ContactCenterCommissionRosterService;
use App\Services\Reports\Calls\CallAgentResolver;
use App\Services\Reports\Calls\CallClassificationRules;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Resolves only operational Call/Contact Center ownership for Interest views.
 * It never changes the stored projection or claims a historical delegation.
 */
final class ObservedInterestDelegationResolver
{
    private ?Collection $users = null;

    /** @var array<string, bool> */
    private array $contactRosterByMonth = [];

    public function __construct(
        private readonly CallAgentResolver $agents,
        private readonly CallClassificationRules $rules,
        private readonly ContactCenterCommissionRosterService $contactRoster,
    ) {}

    /** @return array{delegation:string,group:string,zone:string,team:string}|null */
    public function resolve(?string $salesforceId, ?string $ownerName, CarbonInterface|string $referenceDate): ?array
    {
        $salesforceId = trim((string) $salesforceId);
        $ownerName = trim((string) $ownerName);
        $user = $salesforceId !== '' ? $this->users()->get($salesforceId) : null;
        $name = $user?->name ?: $ownerName;
        if ($name === '') {
            return null;
        }

        $resolved = $this->agents->resolve([
            'id' => $salesforceId !== '' ? $salesforceId : null,
            'name' => $name,
            'profile_name' => $user?->profile_name,
        ], [], 'commercial_direct');
        $team = (string) ($resolved['operational_team'] ?? '');
        if (! in_array($team, ['customer_service', 'contact_center'], true)) {
            return null;
        }

        $explicit = $this->rules->forcedTeamForName($name) === $team
            || ($team === 'customer_service' && $this->rules->isCustomerServiceSpecialName($name));
        if ($team === 'contact_center' && ! $explicit && ! $this->contactRosterIsValid($salesforceId, $referenceDate)) {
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
        $usersByOwnerKey = $this->users()
            ->filter(fn (SalesforceUser $user): bool => filled($user->salesforce_id))
            ->keyBy(fn (SalesforceUser $user): string => ObservedInterestOwnerProjection::ownerKey($user->salesforce_id));

        foreach ($ownerLabels as $ownerKey => $ownerName) {
            $user = $usersByOwnerKey->get((string) $ownerKey);
            $assignment = $this->resolve($user?->salesforce_id, $user?->name ?: $ownerName, $referenceDate);
            if ($assignment !== null) {
                $resolved[(string) $ownerKey] = $assignment;
            }
        }

        return $resolved;
    }

    private function contactRosterIsValid(string $salesforceId, CarbonInterface|string $referenceDate): bool
    {
        if ($salesforceId === '') {
            return false;
        }

        $month = CarbonImmutable::parse($referenceDate)->format('Y-m');
        $this->contactRosterByMonth[$month] ??= $this->contactRoster->membersForMonth($month)
            ->pluck('salesforce_user_id')->flip()->all();

        return isset($this->contactRosterByMonth[$month][$salesforceId]);
    }

    /** @return Collection<int, SalesforceUser> */
    private function users(): Collection
    {
        return $this->users ??= SalesforceUser::query()
            ->get(['salesforce_id', 'name', 'profile_name', 'user_delegation'])
            ->keyBy('salesforce_id');
    }
}
