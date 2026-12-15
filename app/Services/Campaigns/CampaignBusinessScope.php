<?php

namespace App\Services\Campaigns;

use InvalidArgumentException;

/**
 * Central, provider-account based business scope registry for Campaigns.
 *
 * A campaign name is deliberately never used to route a row to a business.
 */
final class CampaignBusinessScope
{
    public const HR_MOTOR = 'hr_motor';

    public const HR_NEW_CARS = 'hr_new_cars';

    public const HR_RENTING = 'hr_renting';

    public const CONSOLIDATED = 'consolidated';

    public static function names(): array
    {
        return array_keys((array) config('campaigns.business_scopes', []));
    }

    public static function normalize(mixed $scope): string
    {
        $scope = trim((string) $scope);
        if ($scope === '') {
            return self::HR_MOTOR;
        }

        if (! in_array($scope, self::names(), true)) {
            throw new InvalidArgumentException('Ámbito de negocio de Campañas no válido.');
        }

        return $scope;
    }

    public static function label(string $scope): string
    {
        return (string) (config("campaigns.business_scopes.{$scope}.label") ?? $scope);
    }

    public static function options(): array
    {
        return array_map(static fn (string $scope): array => [
            'value' => $scope,
            'label' => self::label($scope),
        ], self::names());
    }

    public static function accounts(string $scope, ?string $platform = null): array
    {
        $scope = self::normalize($scope);
        if ($scope === self::CONSOLIDATED) {
            $accounts = [];
            foreach (self::names() as $candidate) {
                if ($candidate === self::CONSOLIDATED) {
                    continue;
                }
                foreach ((array) config("campaigns.business_scopes.{$candidate}.accounts", []) as $candidatePlatform => $ids) {
                    foreach ((array) $ids as $id) {
                        $accounts[$candidatePlatform][] = (string) $id;
                    }
                }
            }

            return $platform === null
                ? $accounts
                : array_values(array_unique($accounts[$platform] ?? []));
        }

        $accounts = (array) config("campaigns.business_scopes.{$scope}.accounts", []);

        return $platform === null
            ? array_map(static fn (array $ids): array => array_values(array_unique(array_map('strval', $ids))), $accounts)
            : array_values(array_unique(array_map('strval', (array) ($accounts[$platform] ?? []))));
    }

    public static function accountPairs(string $scope): array
    {
        $pairs = [];
        foreach (self::accounts($scope) as $platform => $ids) {
            foreach ($ids as $accountId) {
                $pairs[] = ['platform' => (string) $platform, 'account_id' => (string) $accountId];
            }
        }

        return $pairs;
    }

    public static function scopeFor(?string $platform, mixed $accountId): ?string
    {
        $platform = trim((string) $platform);
        $accountId = trim((string) $accountId);
        if ($platform === '' || $accountId === '') {
            return null;
        }

        foreach (self::names() as $scope) {
            if ($scope === self::CONSOLIDATED) {
                continue;
            }
            if (in_array($accountId, self::accounts($scope, $platform), true)) {
                return $scope;
            }
        }

        return null;
    }

    public static function matches(string $scope, ?string $platform, mixed $accountId): bool
    {
        $scope = self::normalize($scope);

        return $platform !== null
            && in_array((string) $accountId, self::accounts($scope, $platform), true);
    }

    public static function hasCommercialMetrics(string $scope): bool
    {
        $scope = self::normalize($scope);

        return (bool) config("campaigns.business_scopes.{$scope}.commercial_metrics", false);
    }

    public static function capability(string $scope): array
    {
        $scope = self::normalize($scope);

        return [
            'platform_metrics' => true,
            'acquisition_metrics' => true,
            'interest_metrics' => true,
            'commercial_metrics' => self::hasCommercialMetrics($scope),
        ];
    }
}
