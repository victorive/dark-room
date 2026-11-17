<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Billing\Money;

final readonly class Quote
{
    public function __construct(
        public TokenUsage $expectedTokens,
        public TokenUsage $maxTokens,
        public Money $expectedCost,
        public Money $maxCost,
        public Money $expectedCharge,
        public Money $maxCharge,
        public TokenRates $rates,
    ) {}
}
