<?php

declare(strict_types=1);

namespace Tests\Feature\Generations;

use App\Domain\Generations\GenerationStatus;
use App\Domain\Operations\WebhookRejections;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

final class WebhookTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    private User $user;

    private Generation $generation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPixelforge();
        $this->fakePixelforge();

        $this->user = $this->fundedUser(500);
        $this->generation = $this->submit($this->user);
    }

    public function test_success_records_the_exact_actual_cost_and_charge(): void
    {
        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($this->generation, 'succeeded')))
            ->assertOk()
            ->assertJson(['outcome' => 'applied']);

        $generation = $this->generation->refresh();

        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        // (6×5 + 1100×40 + 1500×12.5) / 1e6 = $0.06278; ×1.25 = $0.078475
        $this->assertSame('0.062780000000', $generation->providerCost?->toUsdString());
        $this->assertSame('0.078475000000', $generation->charge?->toUsdString());
        $this->assertNotNull($generation->image_url);
        $this->assertSame(['charge' => 1, 'hold' => 1, 'hold_release' => 1], $this->ledgerTypes($generation));
        $this->assertSame('4.921525000000', $this->user->refresh()->balance->toUsdString());
        $this->assertLedgerMatchesBalance($this->user);
    }

    public function test_rate_drift_is_charged_at_the_applied_rates_and_refreshes_the_price_cache(): void
    {
        $this->assertTrue(Cache::has('pixelforge.pricing.v1'), 'Quote should have cached the price list.');
        $raised = [...PixelforgeFixtures::rates(), 'output_tokens' => '48.00'];

        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($this->generation, 'succeeded', ['rates' => $raised])))->assertOk();

        // (6×5 + 1100×48 + 1500×12.5) / 1e6 = $0.07158; ×1.25 = $0.089475
        $this->assertSame('0.089475000000', $this->generation->refresh()->charge?->toUsdString());
        $this->assertFalse(Cache::has('pixelforge.pricing.v1'), 'Stale price list should be dropped.');
    }

    public function test_the_same_event_delivered_twice_is_recorded_once(): void
    {
        $event = $this->event('generation.succeeded', $this->snapshotOf($this->generation, 'succeeded'));

        $this->deliver($event)->assertOk()->assertJson(['outcome' => 'applied']);
        $this->deliver($event)->assertOk()->assertJson(['outcome' => 'duplicate']);

        $this->assertSame(1, WebhookEvent::query()->count());
        $this->assertSame(2, WebhookEvent::query()->sole()->delivery_count);
        $this->assertSame(1, $this->ledgerTypes($this->generation)['charge']);
        $this->assertSame('4.921525000000', $this->user->refresh()->balance->toUsdString());
    }

    public function test_distinct_events_for_the_same_outcome_still_charge_once(): void
    {
        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($this->generation, 'succeeded')))->assertOk();
        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($this->generation, 'succeeded')))->assertOk();

        $this->assertSame(2, WebhookEvent::query()->count());
        $this->assertSame(1, $this->ledgerTypes($this->generation)['charge']);
        $this->assertLedgerMatchesBalance($this->user);
    }

    public function test_processing_arriving_after_succeeded_does_not_regress(): void
    {
        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($this->generation, 'succeeded')))->assertOk();
        $this->deliver($this->event('generation.processing', $this->snapshotOf($this->generation, 'processing')))->assertOk();

        $this->assertSame(GenerationStatus::Succeeded, $this->generation->refresh()->status);
    }

    public function test_failed_after_succeeded_is_ignored_and_never_refunds(): void
    {
        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($this->generation, 'succeeded')))->assertOk();
        $this->deliver($this->event('generation.failed', $this->snapshotOf($this->generation, 'failed')))->assertOk();

        $this->assertSame(GenerationStatus::Succeeded, $this->generation->refresh()->status);
        $this->assertSame(['charge' => 1, 'hold' => 1, 'hold_release' => 1], $this->ledgerTypes($this->generation));
    }

    public function test_failed_generation_costs_nothing(): void
    {
        $this->deliver($this->event('generation.processing', $this->snapshotOf($this->generation, 'processing')))->assertOk();
        $this->deliver($this->event('generation.failed', $this->snapshotOf($this->generation, 'failed')))->assertOk();

        $generation = $this->generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('generation_failed', $generation->error_code);
        $this->assertNull($generation->charge);
        $this->assertSame(['hold' => 1, 'hold_release' => 1], $this->ledgerTypes($generation));
        $this->assertSame('5.000000000000', $this->user->refresh()->balance->toUsdString());
    }

    public function test_processing_advances_a_queued_generation(): void
    {
        $this->deliver($this->event('generation.processing', $this->snapshotOf($this->generation, 'processing')))->assertOk();

        $this->assertSame(GenerationStatus::Processing, $this->generation->refresh()->status);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badSignatures(): iterable
    {
        yield 'tampered body' => ['tampered'];
        yield 'wrong secret' => ['wrong-secret'];
        yield 'stale timestamp' => ['stale'];
        yield 'future timestamp' => ['future'];
        yield 'malformed header' => ['malformed'];
        yield 'missing v1' => ['missing-v1'];
    }

    #[DataProvider('badSignatures')]
    public function test_unverified_deliveries_are_rejected_and_not_recorded(string $case): void
    {
        $event = $this->event('generation.succeeded', $this->snapshotOf($this->generation, 'succeeded'));
        $body = json_encode($event, JSON_THROW_ON_ERROR);

        $signature = match ($case) {
            'tampered' => $this->signature(str_replace('1100', '1', $body)),
            'wrong-secret' => $this->signature($body, secret: 'whsec_other'),
            'stale' => $this->signature($body, now()->subSeconds(301)->getTimestamp()),
            'future' => $this->signature($body, now()->addSeconds(301)->getTimestamp()),
            'malformed' => 'garbage',
            'missing-v1' => 't='.now()->getTimestamp(),
        };

        $this->deliver($event, $signature)->assertStatus(400);

        $this->assertSame(0, WebhookEvent::query()->count());
        $this->assertSame(GenerationStatus::Queued, $this->generation->refresh()->status);
        $this->assertSame(1, app(WebhookRejections::class)->last24Hours());
    }

    public function test_accepted_deliveries_do_not_count_as_rejections(): void
    {
        $event = $this->event('generation.succeeded', $this->snapshotOf($this->generation, 'succeeded'));
        $this->deliver($event, $this->signature(json_encode($event, JSON_THROW_ON_ERROR)))->assertOk();

        $this->assertSame(0, app(WebhookRejections::class)->last24Hours());
    }

    public function test_missing_signature_header_is_rejected(): void
    {
        $this->call('POST', '/webhooks/pixelforge', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(400);
    }

    public function test_signature_inside_the_tolerance_window_is_accepted(): void
    {
        $event = $this->event('ping', []);
        $body = json_encode($event, JSON_THROW_ON_ERROR);

        $this->deliver($event, $this->signature($body, now()->subSeconds(299)->getTimestamp()))->assertOk();
    }

    public function test_misconfigured_secret_fails_closed(): void
    {
        config(['pixelforge.webhook_secret' => '']);
        $event = $this->event('ping', []);

        $this->deliver($event, $this->signature(json_encode($event, JSON_THROW_ON_ERROR), secret: ''))->assertStatus(400);
    }

    public function test_ping_and_unknown_generations_are_acknowledged_without_side_effects(): void
    {
        $this->deliver($this->event('ping', []))->assertOk()->assertJson(['outcome' => 'ignored']);

        $foreign = $this->snapshotOf($this->generation, 'succeeded', ['id' => 'gen_someone_else', 'metadata' => []]);
        $this->deliver($this->event('generation.succeeded', $foreign))->assertOk()->assertJson(['outcome' => 'ignored']);

        $this->assertSame(GenerationStatus::Queued, $this->generation->refresh()->status);
    }

    public function test_verified_but_malformed_event_is_rejected_without_being_recorded(): void
    {
        $body = '{"id":"evt_1","type":"generation.succeeded","data":{"object":{"id":"gen_x","status":"bogus"}}}';

        $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => $this->signature($body),
        ], $body)->assertStatus(400);

        $this->assertSame(0, WebhookEvent::query()->count());
    }
}
