<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\BillingSummary;
use App\Domain\Billing\Ledger;
use App\Domain\Billing\Money;
use App\Domain\Generations\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithPixelforge;
use Tests\TestCase;

final class LedgerVerifierTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPixelforge();
        $this->fakePixelforge();
    }

    public function test_consistent_books_pass(): void
    {
        $user = $this->fundedUser(500);
        $generation = $this->submit($user);
        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($generation, 'succeeded')))->assertOk();
        $this->submit($user); // still in flight: an open hold is fine

        $this->artisan('ledger:verify')->expectsOutput('Ledger consistent.')->assertSuccessful();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function breaches(): iterable
    {
        yield 'cached balance drifted' => ['drift_balance', 'cached balance'];
        yield 'success charged twice' => ['double_charge', 'expected exactly 1'];
        yield 'charge not cost x markup' => ['wrong_charge', 'cost × markup'];
        yield 'finished hold never released' => ['unreleased_hold', 'never released'];
        yield 'failed generation charged' => ['charged_failure', 'but a charge was recorded'];
    }

    #[DataProvider('breaches')]
    public function test_each_kind_of_breach_is_reported(string $breach, string $message): void
    {
        $user = $this->fundedUser(500);
        $generation = $this->submit($user);
        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($generation, 'succeeded')))->assertOk();

        match ($breach) {
            'drift_balance' => DB::table('users')->where('id', $user->id)->increment('balance_picos'),
            'double_charge' => DB::statement('ALTER TABLE ledger_entries DROP CONSTRAINT ledger_entries_generation_id_type_unique')
                + DB::table('ledger_entries')->insert(['user_id' => $user->id, 'generation_id' => $generation->id, 'type' => 'charge', 'amount_picos' => -1]),
            'wrong_charge' => DB::table('ledger_entries')->where('generation_id', $generation->id)->where('type', 'charge')->decrement('amount_picos'),
            'unreleased_hold' => DB::table('ledger_entries')->where('generation_id', $generation->id)->where('type', 'hold_release')->delete(),
            'charged_failure' => $this->chargeAFailedGeneration($user),
        };

        $this->artisan('ledger:verify')->expectsOutputToContain($message)->assertFailed();
    }

    public function test_database_refuses_a_charge_on_a_generation_that_did_not_succeed(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('generations_charged_iff_succeeded');

        Generation::factory()->submitted(GenerationStatus::Failed)->create(['charge_picos' => 1, 'provider_cost_picos' => 1]);
    }

    public function test_database_refuses_a_success_without_a_recorded_cost(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('generations_charged_iff_succeeded');

        Generation::factory()->submitted(GenerationStatus::Succeeded)->create();
    }

    public function test_summary_separates_available_held_and_spent(): void
    {
        $user = $this->fundedUser(500);
        $settled = $this->submit($user);
        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($settled, 'succeeded')))->assertOk();
        $inFlight = $this->submit($user);

        $summary = app(BillingSummary::class)->for($user->refresh());

        $this->assertSame($inFlight->max_charge_picos, $summary['held']->picos);
        $this->assertSame(78_475_000_000, $summary['spent']->picos);
        $this->assertSame(Money::ofCents(500)->picos, $summary['available']->picos + $summary['held']->picos + $summary['spent']->picos);
    }

    private function chargeAFailedGeneration(User $user): void
    {
        $failed = Generation::factory()->for($user)->submitted(GenerationStatus::Failed)->create();
        DB::transaction(fn () => app(Ledger::class)->hold($failed, Money::ofCents(1)));
        app(Ledger::class)->releaseHold($failed);
        app(Ledger::class)->charge($failed, Money::ofCents(1));
    }
}
