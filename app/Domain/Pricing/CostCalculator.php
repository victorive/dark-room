<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Billing\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class CostCalculator
{
    public static function cost(TokenUsage $usage, TokenRates $rates): Money
    {
        return self::part($usage->inputText, $rates->inputText)
            ->plus(self::part($usage->inputImage, $rates->inputImage))
            ->plus(self::part($usage->output, $rates->output))
            ->plus(self::part($usage->reasoning, $rates->reasoning));
    }

    private static function part(int $tokens, BigDecimal $ratePerMillion): Money
    {
        return Money::ofUsd($ratePerMillion->multipliedBy($tokens)->dividedBy(1_000_000, Money::SCALE, RoundingMode::Unnecessary));
    }
}
