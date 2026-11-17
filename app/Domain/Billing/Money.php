<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use JsonSerializable;
use OverflowException;
use Stringable;

/**
 * An exact USD amount as an integer number of picodollars (1e-12 USD). Pixelforge costs have 9
 * decimals, so cost x 1.25 is always a whole number of picodollars: nothing is rounded.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    public const int SCALE = 12;

    public const int PICOS_PER_USD = 1_000_000_000_000;

    public const int PICOS_PER_CENT = 10_000_000_000;

    private function __construct(public int $picos) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public static function ofPicos(int $picos): self
    {
        return new self($picos);
    }

    public static function ofCents(int $cents): self
    {
        return new self(self::checked($cents * self::PICOS_PER_CENT));
    }

    /**
     * Throws instead of silently rounding an amount finer than a picodollar.
     */
    public static function ofUsd(BigNumber|string $usd, RoundingMode $rounding = RoundingMode::Unnecessary): self
    {
        $picos = BigDecimal::of($usd)
            ->multipliedBy(self::PICOS_PER_USD)
            ->toScale(0, $rounding);

        return new self($picos->toInt());
    }

    public function plus(self $other): self
    {
        return new self(self::checked($this->picos + $other->picos));
    }

    public function minus(self $other): self
    {
        return new self(self::checked($this->picos - $other->picos));
    }

    public function negated(): self
    {
        return new self(self::checked(-$this->picos));
    }

    public function multipliedBy(BigNumber|string $factor, RoundingMode $rounding): self
    {
        $picos = BigDecimal::of($this->picos)
            ->multipliedBy(BigDecimal::of($factor))
            ->toScale(0, $rounding);

        return new self($picos->toInt());
    }

    public function isZero(): bool
    {
        return $this->picos === 0;
    }

    public function isNegative(): bool
    {
        return $this->picos < 0;
    }

    public function isGreaterThanOrEqualTo(self $other): bool
    {
        return $this->picos >= $other->picos;
    }

    public function isLessThan(self $other): bool
    {
        return $this->picos < $other->picos;
    }

    public function equals(self $other): bool
    {
        return $this->picos === $other->picos;
    }

    public function toDecimal(): BigDecimal
    {
        return BigDecimal::ofUnscaledValue($this->picos, self::SCALE);
    }

    public function toUsdString(): string
    {
        return (string) $this->toDecimal();
    }

    /**
     * @param  int<0, 12>  $decimals
     */
    public function format(int $decimals = 4, RoundingMode $rounding = RoundingMode::HalfUp): string
    {
        $value = $this->toDecimal()->toScale($decimals, $rounding);
        $sign = $value->isNegative() ? '-' : '';

        return $sign.'$'.$value->abs();
    }

    /**
     * @return array{picos: string, usd: string}
     */
    public function jsonSerialize(): array
    {
        // Picos as a string: JavaScript numbers lose integer precision above 2^53.
        return ['picos' => (string) $this->picos, 'usd' => $this->toUsdString()];
    }

    public function __toString(): string
    {
        return $this->format(6);
    }

    private static function checked(int|float $result): int
    {
        // PHP silently promotes an overflowing int to float; refuse instead of losing precision.
        if (! is_int($result)) {
            throw new OverflowException('Money arithmetic overflowed 64-bit picodollars.');
        }

        return $result;
    }
}
