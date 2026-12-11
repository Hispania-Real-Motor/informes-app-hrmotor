<?php

namespace App\Services\Reports\CommercialCommissions;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CommercialCommissionDelegationReviewsService
{
    public function __construct(
        private readonly CommercialCommissionFormulaConfigService $formulaConfig,
    ) {}

    public function forMonthAndDelegations(CarbonImmutable $month, Collection $delegationLabels, bool $refresh = false): array
    {
        $normalizedLabels = $delegationLabels
            ->filter()
            ->map(fn (mixed $label) => (string) $label)
            ->unique()
            ->values();
        $endpoint = trim((string) config('services.internal_reviews.endpoint', ''));
        $user = trim((string) config('services.internal_reviews.user', ''));
        $password = (string) config('services.internal_reviews.password', '');

        if ($endpoint === '' || $user === '' || $password === '') {
            Log::warning('Endpoint interno de reseñas no configurado.', [
                'integration' => 'internal_reviews',
                'status' => 'not_configured',
                'month' => $month->format('Y-m'),
            ]);

            return $normalizedLabels
                ->mapWithKeys(fn (string $label) => [$label => $this->emptyPayload(
                    'not_configured',
                    $this->formulaConfig->googleReviewsLocationForDelegation($label),
                )])
                ->all();
        }

        $monthParam = $month->format('m-y');
        $timeout = min(5, max(1, (int) config('services.internal_reviews.timeout', 5)));
        $results = [];
        $ttl = $this->cacheTtlForMonth($month);
        $uncachedLabels = collect();

        foreach ($normalizedLabels as $delegationLabel) {
            $cacheKey = $this->cacheKey($monthParam, $delegationLabel);
            $cached = $refresh ? null : Cache::get($cacheKey);

            if (is_array($cached)) {
                $results[$delegationLabel] = $this->normalizePayload($cached);

                continue;
            }

            $uncachedLabels->push($delegationLabel);
        }

        if ($uncachedLabels->isNotEmpty()) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($uncachedLabels, $endpoint, $monthParam, $user, $password, $timeout): array {
                    $requests = [];

                    foreach ($uncachedLabels as $delegationLabel) {
                        $location = $this->formulaConfig->googleReviewsLocationForDelegation($delegationLabel);

                        if ($location === null) {
                            continue;
                        }

                        $requests[$delegationLabel] = $pool
                            ->as($delegationLabel)
                            ->acceptJson()
                            ->connectTimeout($timeout)
                            ->timeout($timeout)
                            ->withBasicAuth($user, $password)
                            ->get($endpoint, [
                                'month' => $monthParam,
                                'location' => $location,
                            ]);
                    }

                    return $requests;
                });
            } catch (\Throwable $exception) {
                foreach ($uncachedLabels as $delegationLabel) {
                    Log::warning('Fallo controlado al consultar reseñas internas.', [
                        'integration' => 'internal_reviews',
                        'status' => 'transport_error',
                        'delegation' => $delegationLabel,
                        'location' => $this->formulaConfig->googleReviewsLocationForDelegation($delegationLabel),
                        'http_status' => null,
                        'technical_reason' => 'remote_transport_error',
                        'exception_type' => $exception::class,
                        'month' => $month->format('Y-m'),
                    ]);
                    $results[$delegationLabel] = $this->emptyPayload(
                        'transport_error',
                        $this->formulaConfig->googleReviewsLocationForDelegation($delegationLabel),
                    );
                }

                return $results;
            }

            foreach ($uncachedLabels as $delegationLabel) {
                $cacheKey = $this->cacheKey($monthParam, $delegationLabel);
                $response = $responses[$delegationLabel] ?? null;
                $location = $this->formulaConfig->googleReviewsLocationForDelegation($delegationLabel);

                if (! $response instanceof Response) {
                    $results[$delegationLabel] = $this->emptyPayload('not_mapped', $location);

                    continue;
                }

                if (! $response->successful()) {
                    Log::warning('Respuesta no satisfactoria de reseñas internas.', [
                        'integration' => 'internal_reviews',
                        'status' => 'remote_error',
                        'delegation' => $delegationLabel,
                        'location' => $location,
                        'http_status' => $response->status(),
                        'technical_reason' => 'remote_http_error',
                        'month' => $month->format('Y-m'),
                    ]);
                    $results[$delegationLabel] = $this->emptyPayload('remote_error', $location, $response->status());

                    continue;
                }

                $payload = $this->normalizePayload([
                    ...(array) $response->json(),
                    'mapping_location' => $location,
                    'remote_status' => $response->status(),
                    'fetched_at' => now()->toIso8601String(),
                ]);
                $results[$delegationLabel] = $payload;
                Cache::put($cacheKey, $payload, $ttl);
            }
        }

        return $results;
    }

    private function cacheKey(string $monthParam, string $delegationLabel): string
    {
        return 'commercial-commissions:delegation-reviews:v3:'.$monthParam.':'.$this->formulaConfig->delegationKey($delegationLabel);
    }

    private function cacheTtlForMonth(CarbonImmutable $month): \DateTimeInterface
    {
        $minutes = max(1, (int) config('services.internal_reviews.cache_minutes', 15));

        return now()->addMinutes($minutes);
    }

    private function normalizePayload(array $payload): array
    {
        $rawCount = data_get($payload, 'reviews_count');
        $rawRating = data_get($payload, 'average_rating');
        $technicalStatus = 'available';
        if (! is_numeric($rawCount) || ($rawCount < 0) || ($rawCount == 0 && $rawRating !== null) || ($rawCount > 0 && ! is_numeric($rawRating))) {
            $technicalStatus = 'invalid_payload';
        }

        return [
            'reviews_count' => is_numeric($rawCount) ? max(0, (int) $rawCount) : null,
            'average_rating' => is_numeric($rawRating)
                ? (float) $rawRating
                : null,
            'technical_status' => $technicalStatus,
            'technical_reason' => $technicalStatus === 'available'
                ? 'valid_zero_or_nonzero_response'
                : 'invalid_review_payload',
            'mapping_location' => filled($payload['mapping_location'] ?? null) ? (string) $payload['mapping_location'] : null,
            'remote_status' => is_numeric($payload['remote_status'] ?? null)
                ? (int) $payload['remote_status']
                : null,
            'fetched_at' => filled($payload['fetched_at'] ?? null) ? (string) $payload['fetched_at'] : null,
        ];
    }

    private function emptyPayload(string $technicalStatus, ?string $mappingLocation = null, ?int $remoteStatus = null): array
    {
        return [
            'reviews_count' => in_array($technicalStatus, ['not_configured', 'not_mapped', 'remote_error', 'transport_error'], true)
                ? null
                : 0,
            'average_rating' => null,
            'technical_status' => $technicalStatus,
            'technical_reason' => match ($technicalStatus) {
                'not_mapped' => 'delegation_without_configured_location',
                'remote_error' => 'remote_http_error',
                'transport_error' => 'remote_transport_error',
                'not_configured' => 'integration_credentials_or_endpoint_missing',
                default => $technicalStatus,
            },
            'mapping_location' => $mappingLocation,
            'remote_status' => $remoteStatus,
            'fetched_at' => null,
        ];
    }
}
