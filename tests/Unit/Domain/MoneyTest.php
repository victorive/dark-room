<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Billing\Money;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function usdStrings(): iterable
    {
        yield 'provider 9dp string' => ['0.046125000', 46_125_000_000];
        yield 'one picodollar' => ['0.000000000001', 1];
        yield 'whole dollars' => ['5', 5_000_000_000_000];
        yield 'zero' => ['0.000000000', 0];
        yield 'negative' => ['-0.25', -250_000_000_000];
    }

    #[DataProvider('usdStrings')]
    public function test_it_parses_exact_usd_strings(string $usd, int $expectedPicos): void
    {
        $this->assertSame($expectedPicos, Money::ofUsd($usd)->picos);
    }

    public function test_it_refuses_to_silently_round_sub_picodollar_amounts(): void
    {
        $this->expectException(RoundingNecessaryException::class);

        Money::ofUsd('0.0000000000001');
    }

    public function test_cents_convert_exactly(): void
    {
        $this->assertSame('5.000000000000', Money::ofCents(500)->toUsdString());
    }

    public function test_arithmetic_is_exact(): void
    {
        $a = Money::ofUsd('0.1');
        $b = Money::ofUsd('0.2');

        $this->assertTrue($a->plus($b)->equals(Money::ofUsd('0.3')));
        $this->assertTrue($b->minus($a)->equals($a));
        $this->assertSame(-100_000_000_000, $a->negated()->picos);
    }

    public function test_arithmetic_refuses_to_overflow_into_float(): void
    {
        $this->expectException(OverflowException::class);

        Money::ofPicos(PHP_INT_MAX)->plus(Money::ofPicos(1));
    }

    public function test_multiplication_rounds_only_in_the_requested_direction(): void
    {
        $this->assertSame(2, Money::ofPicos(1)->multipliedBy('1.25', RoundingMode::Up)->picos);
        $this->assertSame(1, Money::ofPicos(1)->multipliedBy('1.25', RoundingMode::Down)->picos);
    }

    /**
     * @return iterable<string, array{int, int, RoundingMode, string}>
     */
    public static function displayCases(): iterable
    {
        yield 'four decimals half up' => [467_343_750_000, 4, RoundingMode::HalfUp, '$0.4673'];
        yield 'balance rounded down to cents' => [9_999_999_999_999, 2, RoundingMode::Down, '$9.99'];
        yield 'negative' => [-250_000_000_000, 2, RoundingMode::HalfUp, '-$0.25'];
    }

    #[DataProvider('displayCases')]
    public function test_it_formats_for_display(int $picos, int $decimals, RoundingMode $rounding, string $expected): void
    {
        $this->assertSame($expected, Money::ofPicos($picos)->format($decimals, $rounding));
    }

    public function test_json_carries_picos_as_a_string_for_javascript_safety(): void
    {
        $this->assertSame(
            '{"picos":"373875000000","usd":"0.373875000000"}',
            json_encode(Money::ofUsd('0.373875')),
        );
    }
}
