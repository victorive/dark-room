<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\BillingSummary;
use App\Domain\Billing\Exceptions\BillingFailure;
use App\Domain\Billing\Ledger;
use App\Domain\Billing\Money;
use App\Domain\Generations\Data\GenerationSpec;
use App\Domain\Generations\GenerationStatus;
use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;
use App\Domain\Pricing\Markup;
use App\Domain\Pricing\PricingSchedule;
use App\Domain\Pricing\QuoteCalculator;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

/**
 * Random sequences of everything that can happen to money. After every step: no credit is created
 * or destroyed (bought = available + held + spent), balances equal the ledger, nothing goes negative.
 */
final class ConservationTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    private const int STEPS = 120;

    /** @var array<int, int> user id => picodollars bought */
    private array $bought = [];

    /** @var list<array<string, mixed>> */
    private array $delivered = [];

    private string $mode = 'ok';

    /**
     * @return iterable<string, array{int}>
     */
    public static function seeds(): iterable
    {
        foreach ([1, 7, 42, 2026] as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_money_is_conserved_through_any_sequence_of_events(int $seed): void
    {
        mt_srand($seed);
        Sleep::fake();
        $this->setUpPixelforge();
        $this->fakePixelforge(fn (Request $request) => match ($this->mode) {
            'blocked' => Http::response(PixelforgeFixtures::error('content_policy_violation'), 400),
            'overloaded' => Http::response(PixelforgeFixtures::error('overloaded', 'api_error'), 503, ['Retry-After' => '30']),
            default => Http::response($this->providerQueued($request), 202),
        });

        Http::fake([self::PF_BASE.'/generations/*' => function (Request $request) {
            $generation = Generation::query()->where('provider_id', basename($request->url()))->firstOrFail();

            return Http::response($this->snapshotOf($generation, $generation->status->value));
        }]);

        $users = array_map(fn (int $i): User => $this->fundedUser(500), range(1, 3));
        foreach ($users as $user) {
            $this->bought[$user->id] = Money::ofCents(500)->picos;
        }

        for ($step = 0; $step < self::STEPS; $step++) {
            $this->randomStep($users);
            $this->assertConserved($users);
        }

        $this->mode = 'ok';
        $this->settleEverything();
        $this->assertConserved($users);

        foreach ($users as $user) {
            $this->assertTrue(app(BillingSummary::class)->for($user->refresh())['held']->isZero(), 'A hold was left open.');
        }

        $this->artisan('ledger:verify')->assertSuccessful();
        $this->assertChargesAreExact();
    }

    /**
     * @param  list<User>  $users
     */
    private function randomStep(array $users): void
    {
        $user = $users[mt_rand(0, count($users) - 1)];

        match (mt_rand(1, 10)) {
            1 => $this->topUp($user),
            2, 3, 4 => $this->submitRandom($user),
            5 => $this->mode = ['ok', 'ok', 'blocked', 'overloaded'][mt_rand(0, 3)],
            6, 7 => $this->finishRandom('succeeded'),
            8 => $this->finishRandom('failed'),
            9 => $this->redeliverOrDeliverStale(),
            default => $this->reconcile(),
        };
    }

    private function topUp(User $user): void
    {
        $cents = [500, 1000, 2000][mt_rand(0, 2)];
        app(Ledger::class)->topUp($user, Money::ofCents($cents), (string) Str::uuid());
        $this->bought[$user->id] += Money::ofCents($cents)->picos;
    }

    private function submitRandom(User $user): void
    {
        $spec = new GenerationSpec(
            str_repeat('a', mt_rand(1, 800)),
            ImageSize::cases()[mt_rand(0, 2)],
            ImageQuality::cases()[mt_rand(0, 2)],
            array_fill(0, mt_rand(0, 2), 'https://example.com/r.png'),
        );

        try {
            $this->submit($user->refresh(), $spec);
        } catch (BillingFailure) {
        }
    }

    private function finishRandom(string $status): void
    {
        $generation = Generation::query()->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])->inRandomOrder()->first();

        if ($generation === null) {
            return;
        }

        $overrides = $status === 'succeeded' ? ['usage' => $this->randomUsage($generation)] : [];
        $this->deliverEvent("generation.{$status}", $this->snapshotOf($generation, $status, $overrides));
    }

    private function redeliverOrDeliverStale(): void
    {
        if ($this->delivered !== [] && mt_rand(0, 1) === 1) {
            $this->deliver($this->delivered[mt_rand(0, count($this->delivered) - 1)])->assertOk();

            return;
        }

        $generation = Generation::query()->whereNotNull('provider_id')->inRandomOrder()->first();

        if ($generation !== null) {
            $this->deliverEvent('generation.processing', $this->snapshotOf($generation, 'processing'));
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function deliverEvent(string $type, array $snapshot): void
    {
        $event = $this->event($type, $snapshot);
        $this->delivered[] = $event;
        $this->deliver($event)->assertOk();
    }

    private function reconcile(): void
    {
        $this->travel(2)->minutes();
        $this->artisan('generations:reconcile')->assertSuccessful();
    }

    private function settleEverything(): void
    {
        for ($round = 0; $round < 6; $round++) {
            $this->reconcile();

            Generation::query()->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])->get()
                ->each(fn (Generation $generation) => $this->deliverEvent('generation.succeeded', $this->snapshotOf($generation, 'succeeded', ['usage' => $this->randomUsage($generation)])));
        }

        $this->assertSame(0, Generation::query()->inFlight()->count(), 'Some generations never settled.');
    }

    /**
     * @return array<string, int>
     */
    private function randomUsage(Generation $generation): array
    {
        $schedule = PricingSchedule::fromProviderPayload(PixelforgeFixtures::pricing());
        $quote = QuoteCalculator::quote($generation->spec(), $schedule, app(Markup::class));
        $range = $schedule->reasoningRange($generation->quality);
        $text = mt_rand((int) floor($quote->expectedTokens->inputText * 0.85), $quote->maxTokens->inputText);
        $reasoning = mt_rand($range['min'], $range['max']);

        return [
            'input_text_tokens' => $text,
            'input_image_tokens' => $quote->expectedTokens->inputImage,
            'output_tokens' => $quote->expectedTokens->output,
            'reasoning_tokens' => $reasoning,
            'total_tokens' => $text + $quote->expectedTokens->inputImage + $quote->expectedTokens->output + $reasoning,
        ];
    }

    /**
     * @param  list<User>  $users
     */
    private function assertConserved(array $users): void
    {
        foreach ($users as $user) {
            $user->refresh();
            $ledger = (int) LedgerEntry::query()->where('user_id', $user->id)->sum('amount_picos');
            $summary = app(BillingSummary::class)->for($user);

            $this->assertSame($ledger, $user->balance_picos, 'Cached balance drifted from the ledger.');
            $this->assertGreaterThanOrEqual(0, $summary['available']->picos, 'Available credit went negative.');
            $this->assertSame(
                $this->bought[$user->id],
                $summary['available']->picos + $summary['held']->picos + $summary['spent']->picos,
                'Credit was created or destroyed.',
            );
        }
    }

    /**
     * Cost recomputed with plain integers (picodollars = tokens x USD-per-million x 10^6) so it
     * cannot share a bug with the BigDecimal code under test.
     */
    private function assertChargesAreExact(): void
    {
        $succeeded = Generation::query()->where('status', GenerationStatus::Succeeded)->get();
        $this->assertNotEmpty($succeeded, 'The scenario never completed a generation.');

        foreach ($succeeded as $generation) {
            $usage = $generation->usage ?? [];
            $cost = $usage['input_text_tokens'] * 5_000_000
                + $usage['input_image_tokens'] * 10_000_000
                + $usage['output_tokens'] * 40_000_000
                + $usage['reasoning_tokens'] * 12_500_000;

            $this->assertSame($cost, $generation->provider_cost_picos);
            $this->assertSame(intdiv($cost * 5, 4), $generation->charge_picos);
            $this->assertSame(0, ($cost * 5) % 4, 'The markup stopped being exact.');
            $this->assertLessThanOrEqual($generation->max_charge_picos, $generation->charge_picos, 'The charge exceeded the hold.');
        }
    }
}
