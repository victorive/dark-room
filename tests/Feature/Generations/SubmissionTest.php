<?php

declare(strict_types=1);

namespace Tests\Feature\Generations;

use App\Domain\Billing\Exceptions\BillingFailure;
use App\Domain\Generations\GenerationStatus;
use App\Domain\Generations\GenerationSubmitter;
use App\Domain\Generations\WebhookProcessor;
use App\Models\Generation;
use App\Models\LedgerEntry;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

final class SubmissionTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPixelforge();
        Sleep::fake();
    }

    public function test_submit_holds_the_maximum_charge_and_queues_with_the_provider(): void
    {
        $this->fakePixelforge();
        $user = $this->fundedUser(500);

        $generation = $this->submit($user);

        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame($this->providerIdFor($generation->idempotency_key), $generation->provider_id);
        // "A lighthouse at dawn" = 20 chars → max 6 text tokens; medium square: 1100 output, ≤2000 reasoning.
        // (6×5 + 1100×40 + 2000×12.5) / 1e6 = $0.06903 cost → $0.0862875 max charge.
        $this->assertSame('0.086287500000', $generation->maxCharge->toUsdString());
        $this->assertSame(['hold' => 1], $this->ledgerTypes($generation));
        $this->assertSame('4.913712500000', $user->refresh()->balance->toUsdString());
        $this->assertLedgerMatchesBalance($user);

        Http::assertSent(fn (Request $request): bool => $request->url() === self::PF_BASE.'/generations'
            && $request->hasHeader('Idempotency-Key', $generation->idempotency_key)
            && $this->wireBody($request)['metadata'] === ['generation_id' => $generation->id, 'user_id' => (string) $user->id]);
    }

    public function test_a_racing_duplicate_returns_the_winner_and_rolls_back_its_own_hold(): void
    {
        $user = $this->fundedUser(500);
        $requestId = (string) Str::uuid();

        Http::fake([self::PF_BASE.'/pricing' => function () use ($user, $requestId) {
            Generation::factory()->for($user)->create(['client_request_id' => $requestId]);

            return Http::response(PixelforgeFixtures::pricing());
        }]);

        $winner = app(GenerationSubmitter::class)->open($user, $this->spec(), $requestId);

        $this->assertSame(1, Generation::query()->count());
        $this->assertSame($requestId, $winner->client_request_id);
        $this->assertSame(0, LedgerEntry::query()->where('type', 'hold')->count());
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_unaffordable_generation_is_blocked_before_anything_is_created(): void
    {
        $this->fakePixelforge();
        $user = $this->fundedUser(1);

        try {
            $this->submit($user);
            $this->fail('Expected BillingFailure');
        } catch (BillingFailure) {
        }

        $this->assertSame(0, Generation::query()->count());
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/generations'));
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_overloaded_is_retried_inline_with_the_same_idempotency_key(): void
    {
        $this->fakePixelforge(Http::sequence()
            ->push(PixelforgeFixtures::error('overloaded', 'api_error'), 503, ['Retry-After' => '2'])
            ->pushResponse(Http::response(PixelforgeFixtures::generation('queued'), 202)));

        $generation = $this->submit($this->fundedUser());

        $this->assertSame(GenerationStatus::Queued, $generation->status);
        Sleep::assertSlept(fn ($duration): bool => (int) $duration->totalSeconds === 2, times: 1);

        $keys = Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/generations'))
            ->map(fn (array $pair): string => $pair[0]->header('Idempotency-Key')[0]);
        $this->assertCount(2, $keys);
        $this->assertSame([$generation->idempotency_key], $keys->unique()->values()->all());
    }

    public function test_concurrency_limit_defers_to_the_reconciler_keeping_the_hold(): void
    {
        $this->fakePixelforge(fn () => Http::response(PixelforgeFixtures::error('concurrency_limit_exceeded', 'rate_limit_error'), 429, ['Retry-After' => '5']));
        $user = $this->fundedUser();

        $generation = $this->submit($user);

        $this->assertSame(GenerationStatus::PendingSubmission, $generation->status);
        $this->assertSame(1, $generation->submit_attempts);
        $this->assertSame('concurrency_limit_exceeded', $generation->error_code);
        $this->assertTrue($generation->next_attempt_at?->isAfter(now()->addSeconds(4)));
        $this->assertSame(['hold' => 1], $this->ledgerTypes($generation));
        Sleep::assertNeverSlept();
    }

    public function test_timeout_is_an_unknown_outcome_and_is_deferred_not_failed(): void
    {
        $this->fakePixelforge(fn () => throw new ConnectionException('Operation timed out'));

        $generation = $this->submit($this->fundedUser());

        $this->assertSame(GenerationStatus::PendingSubmission, $generation->status);
        $this->assertSame('unreachable', $generation->error_code);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function permanentRejections(): iterable
    {
        yield 'content policy' => [400, 'content_policy_violation'];
        yield 'validation' => [422, 'validation_failed'];
        yield 'daily limit' => [429, 'daily_limit_exceeded'];
    }

    #[DataProvider('permanentRejections')]
    public function test_permanent_rejection_is_free(int $status, string $code): void
    {
        $this->fakePixelforge(fn () => Http::response(PixelforgeFixtures::error($code), $status));
        $user = $this->fundedUser(500);

        $generation = $this->submit($user);

        $this->assertSame(GenerationStatus::Rejected, $generation->status);
        $this->assertSame($code, $generation->error_code);
        $this->assertNull($generation->charge);
        $this->assertSame(['hold' => 1, 'hold_release' => 1], $this->ledgerTypes($generation));
        $this->assertSame('5.000000000000', $user->refresh()->balance->toUsdString());
    }

    public function test_after_giving_up_a_late_provider_success_is_still_charged_once(): void
    {
        config(['pixelforge.submission.max_attempts' => 1]);
        $this->fakePixelforge(fn () => throw new ConnectionException('timed out'));
        $user = $this->fundedUser(500);

        $generation = $this->submit($user);

        $this->assertSame(GenerationStatus::Rejected, $generation->status);
        $this->assertSame(GenerationSubmitter::ERROR_ABANDONED, $generation->error_code);
        $this->assertSame('5.000000000000', $user->refresh()->balance->toUsdString());

        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($generation, 'succeeded')))->assertOk();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame('0.078475000000', $generation->charge?->toUsdString());
        $this->assertSame(1, $this->ledgerTypes($generation)['charge']);
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_webhook_arriving_before_the_post_response_lands_on_the_right_row(): void
    {
        $user = $this->fundedUser(500);

        $this->fakePixelforge(function (Request $request) {
            $generation = Generation::query()->findOrFail($this->wireBody($request)['metadata']['generation_id']);

            $event = $this->event('generation.succeeded', $this->snapshotOf($generation, 'succeeded'));
            app(WebhookProcessor::class)->process(json_encode($event, JSON_THROW_ON_ERROR));

            return Http::response($this->providerQueued($request), 202);
        });

        $generation = $this->submit($user);

        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(['charge' => 1, 'hold' => 1, 'hold_release' => 1], $this->ledgerTypes($generation));
        $this->assertLedgerMatchesBalance($user);
    }
}
