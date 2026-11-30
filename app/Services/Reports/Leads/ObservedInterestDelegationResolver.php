<?php

namespace App\Services\Reports\Leads;

use App\Models\SalesforceUser;
use App\Services\Reports\CallCenterCommissions\CallCenterCommissionDashboardService;
use App\Services\Reports\Calls\CallClassificationRules;
use App\Services\Reports\ContactCenterCommissions\ContactCenterCommissionRosterService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Resolves only operational Call/Contact Center ownership for Interest views.
 * It never changes the stored projection or claims a historical delegation.
 */
final class ObservedInterestDelegationResolver
{
    public function __construct(
        private readonly CallClassificationRules $rules,
        private readonly ContactCenterCommissionRosterService $contactCenterRoster,
    ) {}

    /** @var array<string, Collection<int, object>> */
    private array $contactMembersByDate = [];

    private ?Collection $salesforceUsers = null;

    /** @var Collection<string, SalesforceUser>|null */
    private ?Collection $salesforceUsersByOwnerKey = null;

    /** @return array{delegation:string,group:string,zone:?string,team:string}|null */
    public function resolve(?string $salesforceId, ?string $ownerName, CarbonInterface|string $referenceDate): ?array
    {
        $referenceDate = CarbonImmutable::parse($referenceDate);
        $ownerName = trim((string) $ownerName);
        $salesforceId = trim((string) $salesforceId);
        if ($ownerName === '' && $salesforceId === '') {
            return null;
        }

        if ($this->contactCenterMember($salesforceId, $ownerName, $referenceDate) !== null) {
            return $this->assignment('Contact Center', 'contact_center');
        }

        if ($this->isAccreditedContactCenterIdentity($salesforceId, $ownerName)) {
            return $this->assignment('Contact Center', 'contact_center');
        }

        if (! $this->isAccreditedCallCenterIdentity($salesforceId, $ownerName)) {
            return null;
        }

        return $this->assignment('Call Center', 'customer_service');
    }

    /** @param array<string,string> $ownerLabels @return array<string,array{delegation:string,group:string,zone:?string,team:string}> */
    public function resolveOwnerLabels(array $ownerLabels, CarbonInterface|string $referenceDate): array
    {
        $referenceDate = CarbonImmutable::parse($referenceDate);
        $contactByOwnerKey = collect();
        $hasNamedOwner = collect($ownerLabels)->contains(fn (mixed $name): bool => filled(trim((string) $name))
            && trim((string) $name) !== 'Sin propietario observado');
        if ($hasNamedOwner) {
            $contactByOwnerKey = $this->contactMembersForDate($referenceDate)
                ->filter(fn (object $member): bool => filled($member->salesforce_user_id))
                ->mapWithKeys(fn (object $member): array => [
                    ObservedInterestOwnerProjection::ownerKey((string) $member->salesforce_user_id) => $member,
                ]);
        }
        $knownUsersByOwnerKey = $hasNamedOwner ? $this->salesforceUsersByOwnerKey() : collect();
        $resolved = [];

        foreach ($ownerLabels as $ownerKey => $ownerName) {
            $ownerKey = (string) $ownerKey;
            $ownerName = trim((string) $ownerName);
            $member = $contactByOwnerKey->get($ownerKey);
            $knownUser = $knownUsersByOwnerKey->get($ownerKey);
            $assignment = $knownUser !== null
                ? $this->resolve((string) $knownUser->salesforce_id, $ownerName, $referenceDate)
                : ($member !== null && $this->namesAgree($ownerName, (string) $member->display_name)
                    ? $this->assignment('Contact Center', 'contact_center')
                    : $this->resolve(null, $ownerName, $referenceDate));

            if ($assignment !== null) {
                $resolved[$ownerKey] = $assignment;
            }
        }

        return $resolved;
    }

    /** @return array{delegation:string,group:string,zone:?string,team:string} */
    private function assignment(string $delegation, string $team): array
    {
        return [
            'delegation' => $delegation,
            'group' => $delegation,
            // These teams do not establish a geographic zone. Keeping this
            // null lets the dashboard preserve the stored observed zone.
            'zone' => null,
            'team' => $team,
        ];
    }

    private function contactCenterMember(string $salesforceId, string $ownerName, CarbonImmutable $referenceDate): ?object
    {
        if ($salesforceId === '') {
            return null;
        }

        $member = $this->contactMembersForDate($referenceDate)->firstWhere('salesforce_user_id', $salesforceId);

        return $member !== null && ($ownerName === '' || $this->namesAgree($ownerName, (string) $member->display_name))
            ? $member
            : null;
    }

    private function isAccreditedCallCenterIdentity(string $salesforceId, string $ownerName): bool
    {
        if (! CallCenterCommissionDashboardService::isAccreditedOwnerName($ownerName)) {
            return false;
        }

        if ($salesforceId === '') {
            return true;
        }

        $identity = $this->salesforceUsers()->get($salesforceId);

        return $identity === null
            || CallCenterCommissionDashboardService::isAccreditedOwnerName((string) $identity->name);
    }

    private function isAccreditedContactCenterIdentity(string $salesforceId, string $ownerName): bool
    {
        if ($this->rules->forcedTeamForName($ownerName) !== 'contact_center') {
            return false;
        }

        // A known Salesforce identity must be present in the dated roster;
        // otherwise an old or contradictory assignment must not be revived by
        // a name-only fallback.
        return $salesforceId === '';
    }

    /** @return Collection<int, object> */
    private function contactMembersForDate(CarbonImmutable $referenceDate): Collection
    {
        $key = $referenceDate->toDateString();

        return $this->contactMembersByDate[$key] ??= $this->contactCenterRoster->membersForDate($referenceDate);
    }

    /** @return Collection<string, SalesforceUser> */
    private function salesforceUsers(): Collection
    {
        return $this->salesforceUsers ??= SalesforceUser::query()
            ->whereNotNull('salesforce_id')
            ->get(['salesforce_id', 'name'])
            ->keyBy('salesforce_id');
    }

    /** @return Collection<string, SalesforceUser> */
    private function salesforceUsersByOwnerKey(): Collection
    {
        return $this->salesforceUsersByOwnerKey ??= $this->salesforceUsers()->mapWithKeys(
            fn (SalesforceUser $user): array => [
                ObservedInterestOwnerProjection::ownerKey((string) $user->salesforce_id) => $user,
            ]
        );
    }

    private function namesAgree(string $left, string $right): bool
    {
        $left = $this->rules->normalizeName($left);
        $right = $this->rules->normalizeName($right);

        if ($left === '' || $right === '') {
            return true;
        }

        if ($left === $right) {
            return true;
        }

        return str_starts_with($left, $right.' ') || str_starts_with($right, $left.' ');
    }
}
