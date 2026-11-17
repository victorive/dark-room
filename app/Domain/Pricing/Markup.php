<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Billing\Money;
use App\Domain\Pricing\Exceptions\PricingFailure;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final readonly class Markup
{
    private function __construct(public BigDecimal $factor) {}

    public static function of(string $factor): self
    {
        $decimal = BigDecimal::of($factor);

        if ($decimal->isLessThan(1)) {
            throw PricingFailure::becauseMarkupBelowCost($factor);
        }

        return new self($decimal);
    }

    /**
     * Exact for 9-decimal costs at 1.25. Any inexact markup rounds up, never undercharging.
     */
    public function apply(Money $cost): Money
    {
        return $cost->multipliedBy($this->factor, RoundingMode::Up);
    }
}
