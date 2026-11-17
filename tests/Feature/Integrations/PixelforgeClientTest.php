<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use App\Domain\Generations\Data\GenerationSpec;
use App\Domain\Generations\GenerationStatus;
use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;
use App\Integrations\Pixelforge\PixelforgeClient;
use App\Integrations\Pixelforge\PixelforgeErrorCode;
use App\Integrations\Pixelforge\PixelforgeException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

final class PixelforgeClientTest extends TestCase
{
    private const string BASE = 'https://pixelforge.test/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['pixelforge.base_url' => self::BASE, 'pixelforge.api_key' => 'pf_test_key']);
        $this->app->forgetInstance(PixelforgeClient::class);
        Http::preventStrayRequests();
    }

    public function test_create_sends_idempotency_key_auth_and_exact_body(): void
    {
        Http::fake([self::BASE.'/generations' => Http::response(PixelforgeFixtures::generation('queued', ['metadata' => ['generation_id' => 'local-1']]), 202)]);

        $generation = $this->client()->createGeneration(
            new GenerationSpec('A lighthouse', ImageSize::Landscape, ImageQuality::High),
            'idem-123',
            ['generation_id' => 'local-1'],
        );

        $this->assertSame('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K', $generation->id);
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame(['generation_id' => 'local-1'], $generation->metadata);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->hasHeader('Idempotency-Key', 'idem-123')
            && $request->hasHeader('Authorization', 'Bearer pf_test_key')
            && $request->body() === '{"prompt":"A lighthouse","size":"1536x1024","quality":"high","metadata":{"generation_id":"local-1"}}');
    }

    public function test_reference_images_are_sent_when_present(): void
    {
        Http::fake([self::BASE.'/generations' => Http::response(PixelforgeFixtures::generation(), 202)]);

        $this->client()->createGeneration(
            new GenerationSpec('x', ImageSize::Square, ImageQuality::Low, ['https://example.com/a.png']),
            'idem',
            [],
        );

        Http::assertSent(fn (Request $request): bool => $request['reference_images'] === ['https://example.com/a.png']);
    }

    public function test_succeeded_generation_parses_usage_rates_and_image(): void
    {
        Http::fake([self::BASE.'/generations/*' => Http::response(PixelforgeFixtures::generation('succeeded'))]);

        $generation = $this->client()->getGeneration('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K');

        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(3184, $generation->usage?->reasoning);
        $this->assertSame('12.50', (string) $generation->rates?->reasoning);
        $this->assertNotNull($generation->imageUrl);
        $this->assertSame('2026-11-05T14:03:29+00:00', $generation->imageUrlExpiresAt?->toIso8601String());
    }

    public function test_only_http_image_urls_are_kept(): void
    {
        Http::fake([self::BASE.'/generations/*' => Http::response(PixelforgeFixtures::generation('succeeded', [
            'image_url' => 'https://pixelforge.test/image.png',
        ]))]);

        $this->assertSame('https://pixelforge.test/image.png', $this->client()->getGeneration('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')->imageUrl);
    }

    /**
     * @param  non-empty-string  $url
     */
    #[DataProvider('unsafeImageUrls')]
    public function test_image_urls_with_other_schemes_are_dropped(string $url): void
    {
        Http::fake([self::BASE.'/generations/*' => Http::response(PixelforgeFixtures::generation('succeeded', [
            'image_url' => $url,
        ]))]);

        $this->assertNull($this->client()->getGeneration('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')->imageUrl);
    }

    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function unsafeImageUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(document.cookie)'];
        yield 'data' => ['data:image/png;base64,AAAA'];
        yield 'file' => ['file:///etc/passwd'];
    }

    /**
     * @return iterable<string, array{int, array<string, mixed>|string, array<string, string>, PixelforgeErrorCode, bool, ?int}>
     */
    public static function errorResponses(): iterable
    {
        yield 'overloaded' => [503, PixelforgeFixtures::error('overloaded', 'api_error'), ['Retry-After' => '2'], PixelforgeErrorCode::Overloaded, true, 2];
        yield 'rate limited' => [429, PixelforgeFixtures::error('rate_limit_exceeded', 'rate_limit_error'), ['Retry-After' => '17'], PixelforgeErrorCode::RateLimitExceeded, true, 17];
        yield 'concurrency' => [429, PixelforgeFixtures::error('concurrency_limit_exceeded', 'rate_limit_error'), ['Retry-After' => '5'], PixelforgeErrorCode::ConcurrencyLimitExceeded, true, 5];
        yield 'daily limit' => [429, PixelforgeFixtures::error('daily_limit_exceeded', 'rate_limit_error'), [], PixelforgeErrorCode::DailyLimitExceeded, false, null];
        yield 'content policy' => [400, PixelforgeFixtures::error('content_policy_violation'), [], PixelforgeErrorCode::ContentPolicyViolation, false, null];
        yield 'validation' => [422, PixelforgeFixtures::error('validation_failed'), [], PixelforgeErrorCode::ValidationFailed, false, null];
        yield 'bad key' => [401, PixelforgeFixtures::error('invalid_api_key', 'authentication_error'), [], PixelforgeErrorCode::InvalidApiKey, false, null];
        yield 'unknown 5xx html body' => [502, '<html>Bad gateway</html>', [], PixelforgeErrorCode::ProviderError, true, null];
    }

    /**
     * @param  array<string, mixed>|string  $body
     * @param  array<string, string>  $headers
     */
    #[DataProvider('errorResponses')]
    public function test_error_responses_map_to_typed_exceptions(
        int $status,
        array|string $body,
        array $headers,
        PixelforgeErrorCode $expectedCode,
        bool $expectedTransient,
        ?int $expectedRetryAfter,
    ): void {
        Http::fake([self::BASE.'/generations' => Http::response($body, $status, $headers)]);

        try {
            $this->client()->createGeneration(new GenerationSpec('x', ImageSize::Square, ImageQuality::Low), 'idem', []);
            $this->fail('Expected PixelforgeException');
        } catch (PixelforgeException $e) {
            $this->assertSame($expectedCode, $e->errorCode);
            $this->assertSame($expectedTransient, $e->isTransient());
            $this->assertSame($expectedRetryAfter, $e->retryAfterSeconds);
            $this->assertSame($status, $e->httpStatus);
        }
    }

    public function test_connection_failure_is_unreachable_and_transient(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        try {
            $this->client()->getGeneration('gen_1');
            $this->fail('Expected PixelforgeException');
        } catch (PixelforgeException $e) {
            $this->assertSame(PixelforgeErrorCode::Unreachable, $e->errorCode);
            $this->assertTrue($e->isTransient());
        }
    }

    public function test_missing_api_key_fails_before_any_request(): void
    {
        config(['pixelforge.api_key' => null]);
        $this->app->forgetInstance(PixelforgeClient::class);

        try {
            $this->client()->getGeneration('gen_1');
            $this->fail('Expected PixelforgeException');
        } catch (PixelforgeException $e) {
            $this->assertSame(PixelforgeErrorCode::InvalidApiKey, $e->errorCode);
        }

        Http::assertNothingSent();
    }

    public function test_pricing_is_fetched_without_credentials(): void
    {
        Http::fake([self::BASE.'/pricing' => Http::response(PixelforgeFixtures::pricing())]);

        $this->assertSame('pricing', $this->client()->pricing()['object']);

        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Authorization'));
    }

    public function test_usage_is_parsed_into_exact_money(): void
    {
        Http::fake([self::BASE.'/usage*' => Http::response([
            'object' => 'usage',
            'data' => [
                ['date' => '2026-11-01', 'generations' => 3, 'input_text_tokens' => 41, 'input_image_tokens' => 0, 'output_tokens' => 3300, 'reasoning_tokens' => 2950, 'cost_usd' => '0.169080000'],
                ['date' => '2026-11-02', 'generations' => 0, 'input_text_tokens' => 0, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0, 'cost_usd' => '0.000000000'],
            ],
        ])]);

        $days = $this->client()->usage(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-02'));

        $this->assertCount(2, $days);
        $this->assertSame(169_080_000_000, $days[0]->cost->picos);
        $this->assertTrue($days[1]->cost->isZero());

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'start_date=2026-11-01&end_date=2026-11-02'));
    }

    private function client(): PixelforgeClient
    {
        return $this->app->make(PixelforgeClient::class);
    }
}
