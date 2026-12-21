<?php

namespace Tests\Unit;

use App\Services\Reports\CommercialCommissions\CommercialCommissionDelegationReviewsService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\CommercialCommissions\StoreManagerCommissionPlanCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CommercialCommissionDelegationReviewsServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.internal_reviews.endpoint', 'https://reviews.example.test/monthly');
        config()->set('services.internal_reviews.user', 'fixture-user');
        config()->set('services.internal_reviews.password', 'fixture-password');
        config()->set('services.internal_reviews.cache_minutes', 15);
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_zero_reviews_is_confirmed_without_inventing_a_positive_average(): void
    {
        Http::fake([
            '*' => Http::response(['reviews_count' => 0, 'average_rating' => null], 200),
        ]);

        $payload = app(CommercialCommissionDelegationReviewsService::class)
            ->forMonthAndDelegations(CarbonImmutable::parse('2026-10-01'), collect(['Alicante']))['Alicante'];

        $this->assertSame(0, $payload['reviews_count']);
        $this->assertNull($payload['average_rating']);
        $this->assertSame('available', $payload['technical_status']);
        $this->assertNotNull($payload['fetched_at']);
        $this->assertSame(200, $payload['remote_status']);
    }

    public function test_confirmed_malaga_aliases_map_only_the_reviews_location_and_keep_distinct_physical_keys(): void
    {
        $formula = app(CommercialCommissionFormulaConfigService::class);

        $this->assertSame('HR Motor || Málaga Centro', $formula->googleReviewsLocationForDelegation('Málaga Almacha'));
        $this->assertSame('HR Motor || Málaga', $formula->googleReviewsLocationForDelegation('Málaga Ortega'));
        $this->assertSame('HR Motor || Málaga Santa Barbara', $formula->googleReviewsLocationForDelegation('Málaga Santa Bárbara'));
        $this->assertSame('HR Motor || Málaga', $formula->googleReviewsLocationForDelegation('Málaga'));
        $this->assertSame('HR Motor || Málaga Centro', $formula->googleReviewsLocationForDelegation('Málaga Centro'));
        $this->assertSame('malaga-almacha', $formula->delegationKey('Málaga Almacha'));
        $this->assertSame('malaga-ortega', $formula->delegationKey('Málaga Ortega'));
        $this->assertSame('malaga-santa-barbara', $formula->delegationKey('Málaga Santa Bárbara'));
    }

    public function test_manresa_uses_the_confirmed_location_and_valid_reviews_keep_the_existing_positive_adjustment(): void
    {
        Http::fake([
            '*' => Http::response(['reviews_count' => 9, 'average_rating' => 4.11], 200),
        ]);

        $formula = app(CommercialCommissionFormulaConfigService::class);
        $this->assertSame('HR Motor Manresa', $formula->googleReviewsLocationForDelegation('Manresa'));
        $this->assertNull($formula->storeManagerReviewExceptionFor('Manresa', '2026-11', 'remote_error'));

        $payload = app(CommercialCommissionDelegationReviewsService::class)
            ->forMonthAndDelegations(CarbonImmutable::parse('2026-11-01'), collect(['Manresa']))['Manresa'];

        $this->assertSame('HR Motor Manresa', $payload['mapping_location']);
        $this->assertSame('available', $payload['technical_status']);
        $this->assertSame(200, $payload['remote_status']);
        $this->assertSame(9, $payload['reviews_count']);
        $this->assertSame(4.11, $payload['average_rating']);
        $this->assertSame(150.0, app(StoreManagerCommissionPlanCalculator::class)->storeReviewAdjustment(
            $payload['reviews_count'],
            $payload['average_rating'],
        ));
    }

    public function test_badajoz_review_exception_is_centralized_by_delegation_period_and_technical_status(): void
    {
        $formula = app(CommercialCommissionFormulaConfigService::class);

        $this->assertNull($formula->storeManagerReviewExceptionFor('Badajoz', '2026-10', 'remote_error'));

        $exception = $formula->storeManagerReviewExceptionFor('Badajoz', '2026-11', 'remote_error');

        $this->assertNotNull($exception);
        $this->assertSame('closed_delegation', $exception['code']);
        $this->assertSame('No aplicable — delegación cerrada', $exception['display_label']);
        $this->assertSame(0.0, $exception['adjustment']);
        $this->assertSame('badajoz', $exception['delegation_key']);
        $this->assertSame('2026-11', $exception['month']);
        $this->assertNotNull($formula->storeManagerReviewExceptionFor('Badajoz', '2026-12', 'transport_error'));
        $this->assertNull($formula->storeManagerReviewExceptionFor('Badajoz', '2026-11', 'available'));
        $this->assertNull($formula->storeManagerReviewExceptionFor('Alicante', '2026-11', 'remote_error'));
    }

    public function test_november_2026_uses_the_confirmed_location_for_each_malaga_alias(): void
    {
        Http::fake(fn ($request) => Http::response([
            'reviews_count' => 1,
            'average_rating' => 4.5,
        ], 200));

        $labels = ['Málaga Almacha', 'Málaga Ortega', 'Málaga Santa Bárbara'];
        $payloads = app(CommercialCommissionDelegationReviewsService::class)
            ->forMonthAndDelegations(CarbonImmutable::parse('2026-11-01'), collect($labels));
        $requests = collect(Http::recorded())->map(fn (array $exchange) => $exchange[0]);

        $this->assertCount(3, $requests);
        $this->assertSame($labels, array_keys($payloads));
        $this->assertEqualsCanonicalizing([
            'HR Motor || Málaga Centro',
            'HR Motor || Málaga',
            'HR Motor || Málaga Santa Barbara',
        ], $requests->map(fn ($request) => $request->data()['location'])->all());
        $this->assertTrue($requests->every(fn ($request): bool => $request->data()['month'] === '11-26'));
        $this->assertTrue($requests->every(fn ($request): bool => $request->data()['location'] !== 'Málaga Santa Bárbara'));
        $this->assertTrue(collect($payloads)->every(fn (array $payload): bool => $payload['remote_status'] === 200));
    }

    public function test_badajoz_http_404_is_a_remote_error_and_not_zero_reviews(): void
    {
        Http::fake(['*' => Http::response(['message' => 'not found'], 404)]);

        $payload = app(CommercialCommissionDelegationReviewsService::class)
            ->forMonthAndDelegations(CarbonImmutable::parse('2026-11-01'), collect(['Badajoz']))['Badajoz'];

        $this->assertSame('remote_error', $payload['technical_status']);
        $this->assertSame('remote_http_error', $payload['technical_reason']);
        $this->assertSame('HR Motor || Badajoz', $payload['mapping_location']);
        $this->assertSame(404, $payload['remote_status']);
        $this->assertNull($payload['reviews_count']);
        $this->assertNull($payload['average_rating']);
    }

    public function test_zero_reviews_with_a_positive_average_is_invalid(): void
    {
        Http::fake([
            '*' => Http::response(['reviews_count' => 0, 'average_rating' => 4.2], 200),
        ]);

        $payload = app(CommercialCommissionDelegationReviewsService::class)
            ->forMonthAndDelegations(CarbonImmutable::parse('2026-10-01'), collect(['Alicante']))['Alicante'];

        $this->assertSame('invalid_payload', $payload['technical_status']);
        $this->assertSame(4.2, $payload['average_rating']);
    }

    public function test_review_average_preserves_precision_below_the_positive_threshold(): void
    {
        Http::fake([
            '*' => Http::response(['reviews_count' => 3, 'average_rating' => 3.995], 200),
        ]);

        $payload = app(CommercialCommissionDelegationReviewsService::class)
            ->forMonthAndDelegations(CarbonImmutable::parse('2026-10-01'), collect(['Alicante']))['Alicante'];

        $this->assertSame('available', $payload['technical_status']);
        $this->assertSame(3.995, $payload['average_rating']);
    }

    public function test_missing_location_mapping_is_distinguished_from_a_valid_zero(): void
    {
        Http::fake();

        $payload = app(CommercialCommissionDelegationReviewsService::class)
            ->forMonthAndDelegations(CarbonImmutable::parse('2026-10-01'), collect(['Delegación no mapeada']))['Delegación no mapeada'];

        $this->assertSame('not_mapped', $payload['technical_status']);
        $this->assertSame('delegation_without_configured_location', $payload['technical_reason']);
        $this->assertNull($payload['fetched_at']);
        Http::assertNothingSent();
    }

    public function test_remote_error_keeps_the_http_failure_separate_from_a_valid_zero_review_response(): void
    {
        Http::fake([
            '*' => Http::response(['message' => 'upstream unavailable'], 503),
        ]);

        $payload = app(CommercialCommissionDelegationReviewsService::class)
            ->forMonthAndDelegations(CarbonImmutable::parse('2026-11-01'), collect(['Alicante']))['Alicante'];

        $this->assertSame('remote_error', $payload['technical_status']);
        $this->assertSame('remote_http_error', $payload['technical_reason']);
        $this->assertSame(503, $payload['remote_status']);
        $this->assertSame('HR Motor || Alicante', $payload['mapping_location']);
        $this->assertNull($payload['reviews_count']);
        $this->assertNull($payload['average_rating']);
    }

    public function test_explicit_refresh_bypasses_the_short_term_cache_without_changing_the_contract(): void
    {
        Http::fakeSequence()
            ->push(['reviews_count' => 1, 'average_rating' => 4.1], 200)
            ->push(['reviews_count' => 2, 'average_rating' => 4.3], 200);
        $service = app(CommercialCommissionDelegationReviewsService::class);
        $month = CarbonImmutable::parse('2026-10-01');

        $first = $service->forMonthAndDelegations($month, collect(['Alicante']))['Alicante'];
        $cached = $service->forMonthAndDelegations($month, collect(['Alicante']))['Alicante'];
        $refreshed = $service->forMonthAndDelegations($month, collect(['Alicante']), true)['Alicante'];

        $this->assertSame(1, $first['reviews_count']);
        $this->assertSame(1, $cached['reviews_count']);
        $this->assertSame(2, $refreshed['reviews_count']);
        Http::assertSentCount(2);
    }
}
