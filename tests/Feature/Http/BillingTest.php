<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BillingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_buying_credits_adds_to_the_balance_once_per_key(): void
    {
        $user = User::factory()->create();
        $key = (string) Str::uuid();

        $this->actingAs($user)->post(route('billing.top-ups.store'), ['amount_cents' => 1000, 'idempotency_key' => $key])
            ->assertRedirect(route('billing.index'));
        $this->actingAs($user)->post(route('billing.top-ups.store'), ['amount_cents' => 1000, 'idempotency_key' => $key]);

        $this->assertSame('$10.00', $user->refresh()->balance->format(2));
        $this->assertSame(1, LedgerEntry::query()->count());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidTopUps(): iterable
    {
        yield 'arbitrary amount' => [['amount_cents' => 123_456_789, 'idempotency_key' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10'], 'amount_cents'];
        yield 'negative amount' => [['amount_cents' => -500, 'idempotency_key' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10'], 'amount_cents'];
        yield 'missing key' => [['amount_cents' => 500], 'idempotency_key'];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidTopUps')]
    public function test_only_offered_packs_can_be_bought(array $payload, string $field): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('billing.top-ups.store'), $payload)->assertSessionHasErrors($field);

        $this->assertSame(0, $user->refresh()->balance_picos);
    }

    public function test_billing_page_shows_balance_and_own_ledger_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($other)->post(route('billing.top-ups.store'), ['amount_cents' => 500, 'idempotency_key' => (string) Str::uuid()]);
        $this->actingAs($user)->post(route('billing.top-ups.store'), ['amount_cents' => 2000, 'idempotency_key' => (string) Str::uuid()]);

        $this->actingAs($user->refresh())->get(route('billing.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Billing')
                ->where('balance', '$20.00')
                ->where('summary.available', '$20.00')
                ->where('summary.held.exact', '$0.000000000000')
                ->has('entries.data', 1)
                ->where('entries.data.0.amount.display', '$20.000000')
                ->has('packs', 3));
    }
}
