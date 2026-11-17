<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Domain\Billing\Exceptions\BillingFailure;
use App\Domain\Billing\Ledger;
use App\Domain\Billing\Money;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithPixelforge;
use Tests\TestCase;

final class LedgerTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    public function test_top_up_credits_once_per_idempotency_key(): void
    {
        $user = User::factory()->create();
        $ledger = app(Ledger::class);

        $first = $ledger->topUp($user, Money::ofCents(500), 'key-1');
        $second = $ledger->topUp($user, Money::ofCents(500), 'key-1');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, LedgerEntry::query()->count());
        $this->assertSame('5.000000000000', $user->refresh()->balance->toUsdString());
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_non_positive_top_up_is_refused(): void
    {
        $this->expectException(BillingFailure::class);

        app(Ledger::class)->topUp(User::factory()->create(), Money::zero(), 'key');
    }

    public function test_hold_refuses_more_than_the_balance(): void
    {
        $user = $this->fundedUser(1);
        $generation = Generation::factory()->for($user)->create(['max_charge_picos' => Money::ofCents(2)->picos]);

        try {
            DB::transaction(fn () => app(Ledger::class)->hold($generation, Money::ofCents(2)));
            $this->fail('Expected BillingFailure');
        } catch (BillingFailure $e) {
            $this->assertSame(Money::ofCents(1)->picos, $e->available?->picos);
        }

        $this->assertLedgerMatchesBalance($user);
    }

    public function test_release_and_charge_are_idempotent(): void
    {
        $user = $this->fundedUser(100);
        $generation = Generation::factory()->for($user)->create();
        $ledger = app(Ledger::class);

        DB::transaction(fn () => $ledger->hold($generation, Money::ofCents(10)));

        foreach (range(1, 3) as $_) {
            $ledger->releaseHold($generation);
            $ledger->charge($generation, Money::ofCents(7));
        }

        $this->assertSame(['charge' => 1, 'hold' => 1, 'hold_release' => 1], $this->ledgerTypes($generation));
        $this->assertSame(Money::ofCents(93)->picos, $user->refresh()->balance_picos);
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_database_refuses_a_second_charge_for_one_generation(): void
    {
        $user = User::factory()->create();
        $generation = Generation::factory()->for($user)->create();
        $row = ['user_id' => $user->id, 'generation_id' => $generation->id, 'type' => 'charge', 'amount_picos' => -1];

        DB::table('ledger_entries')->insert($row);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('ledger_entries')->insert($row);
    }

    /**
     * @return iterable<string, array{string, int, bool}>
     */
    public static function wrongSigns(): iterable
    {
        yield 'positive charge' => ['charge', 5, true];
        yield 'positive hold' => ['hold', 5, true];
        yield 'negative release' => ['hold_release', -5, true];
        yield 'negative top-up' => ['top_up', -5, false];
        yield 'top-up tied to a generation' => ['top_up', 5, true];
        yield 'unknown type' => ['refund', 5, true];
    }

    #[DataProvider('wrongSigns')]
    public function test_database_refuses_entries_moving_money_the_wrong_way(string $type, int $amount, bool $withGeneration): void
    {
        $user = User::factory()->create();
        $generation = Generation::factory()->for($user)->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ledger_entries_type_sign');

        DB::table('ledger_entries')->insert([
            'user_id' => $user->id,
            'generation_id' => $withGeneration ? $generation->id : null,
            'type' => $type,
            'amount_picos' => $amount,
        ]);
    }
}
