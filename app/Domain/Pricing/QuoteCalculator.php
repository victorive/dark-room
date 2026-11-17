<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Generations\Data\GenerationSpec;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class QuoteCalculator
{
    public static function quote(GenerationSpec $spec, PricingSchedule $schedule, Markup $markup): Quote
    {
        $estimatedTextTokens = intdiv($spec->promptLength() + $schedule->charactersPerTextToken - 1, $schedule->charactersPerTextToken);
        $maxTextTokens = BigDecimal::of($estimatedTextTokens)
            ->multipliedBy(BigDecimal::one()->plus($schedule->textTokenVariance))
            ->toScale(0, RoundingMode::Ceiling)
            ->toInt();

        $imageTokens = count($spec->referenceImages) * $schedule->tokensPerReferenceImage;
        $outputTokens = $schedule->outputTokens($spec->quality, $spec->size);
        $reasoning = $schedule->reasoningRange($spec->quality);
        $expectedReasoning = intdiv($reasoning['min'] + $reasoning['max'] + 1, 2);

        $expectedTokens = new TokenUsage($estimatedTextTokens, $imageTokens, $outputTokens, $expectedReasoning);
        $maxTokens = new TokenUsage($maxTextTokens, $imageTokens, $outputTokens, $reasoning['max']);

        $expectedCost = CostCalculator::cost($expectedTokens, $schedule->rates);
        $maxCost = CostCalculator::cost($maxTokens, $schedule->rates);

        return new Quote(
            expectedTokens: $expectedTokens,
            maxTokens: $maxTokens,
            expectedCost: $expectedCost,
            maxCost: $maxCost,
            expectedCharge: $markup->apply($expectedCost),
            maxCharge: $markup->apply($maxCost),
            rates: $schedule->rates,
        );
    }
}
