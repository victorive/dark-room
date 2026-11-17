<?php

declare(strict_types=1);

namespace Tests\Feature\Generations;

use App\Domain\Generations\GenerationReconciler;
use App\Domain\Generations\GenerationStatus;
use App\Models\Generation;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

final class ReconcilerTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPixelforge();
    }

    public function test_deferred_submission_is_resent_with_the_same_key_once_due(): void
    {
        $attempt = 0;
        $this->fakePixelforge(function (Request $request) use (&$attempt) {
            return ++$attempt === 1
                ? Http::response(PixelforgeFixtures::error('concurrency_limit_exceeded', 'rate_limit_error'), 429, ['Retry-After' => '5'])
                : Http::response($this->providerQueued($request), 202);
        });

        $generation = $this->submit($this->fundedUser());
        $this->assertSame(GenerationStatus::PendingSubmission, $generation->status);

        $this->artisan('generations:reconcile')->assertSuccessful();
        $this->assertSame(GenerationStatus::PendingSubmission, $generation->refresh()->status, 'Not due yet.');

        $this->travel(10)->seconds();
        $this->artisan('generations:reconcile')->assertSuccessful();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertNull($generation->error_code);
        $this->assertNull($generation->next_attempt_at);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Idempotency-Key', $generation->idempotency_key));
    }

    public function test_a_freshly_created_pending_row_is_left_to_its_own_request(): void
    {
        $this->fakePixelforge();
        $generation = Generation::factory()->for($this->fundedUser())->create();

        $this->artisan('generations:reconcile')->assertSuccessful();

        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/generations'));
        $this->assertSame(GenerationStatus::PendingSubmission, $generation->refresh()->status);
    }

    public function test_generation_with_a_missed_webhook_is_polled_and_settled(): void
    {
        $this->fakePixelforge();
        $user = $this->fundedUser();
        $generation = $this->submit($user);

        Http::fake([self::PF_BASE.'/generations/*' => Http::response($this->snapshotOf($generation, 'succeeded'))]);

        $this->artisan('generations:reconcile')->assertSuccessful();
        $this->assertSame(GenerationStatus::Queued, $generation->refresh()->status, 'Not stale yet.');

        $this->travel(3)->minutes();
        $this->artisan('generations:reconcile')->assertSuccessful();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertNotNull($generation->last_polled_at);
        $this->assertSame(['charge' => 1, 'hold' => 1, 'hold_release' => 1], $this->ledgerTypes($generation));
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_each_run_leaves_a_heartbeat_for_operations(): void
    {
        $this->fakePixelforge();

        $this->artisan('generations:reconcile')->assertSuccessful();

        $heartbeat = Cache::get(GenerationReconciler::HEARTBEAT_KEY);
        $this->assertIsArray($heartbeat);
        $this->assertSame(0, $heartbeat['submitted']);
        $this->assertSame(now()->toIso8601String(), $heartbeat['ran_at']);
    }

    public function test_requests_per_run_are_capped(): void
    {
        config(['pixelforge.reconcile.max_requests_per_run' => 2]);
        $this->fakePixelforge();
        $user = $this->fundedUser(5000);

        Generation::factory()->count(5)->for($user)->create(['created_at' => now()->subMinutes(5)]);

        $this->artisan('generations:reconcile')->assertSuccessful();

        $this->assertSame(2, Generation::query()->where('status', GenerationStatus::Queued)->count());
    }
}
