<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Billing\Money;
use App\Domain\Generations\Data\GenerationSpec;
use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;
use App\Domain\Pricing\CostCalculator;
use App\Domain\Pricing\Exceptions\PricingFailure;
use App\Domain\Pricing\Markup;
use App\Domain\Pricing\PricingSchedule;
use App\Domain\Pricing\QuoteCalculator;
use App\Domain\Pricing\TokenRates;
use App\Domain\Pricing\TokenUsage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PixelforgeFixtures;

final class PricingTest extends TestCase
{
    public function test_documented_worked_maximum_is_exact(): void
    {
        // Pixelforge docs: high, 1536x1024, 400 characters, 2 reference images, max text and reasoning = $0.373875.
        $spec = new GenerationSpec(
            prompt: str_repeat('a', 400),
            size: ImageSize::Landscape,
            quality: ImageQuality::High,
            referenceImages: ['https://example.com/a.png', 'https://example.com/b.png'],
        );

        $quote = QuoteCalculator::quote($spec, $this->schedule(), Markup::of('1.25'));

        $this->assertSame(115, $quote->maxTokens->inputText);
        $this->assertSame(1530, $quote->maxTokens->inputImage);
        $this->assertSame(6450, $quote->maxTokens->output);
        $this->assertSame(8000, $quote->maxTokens->reasoning);
        $this->assertTrue($quote->maxCost->equals(Money::ofUsd('0.373875')));
        $this->assertTrue($quote->maxCharge->equals(Money::ofUsd('0.46734375')));
    }

    public function test_documented_usage_example_costs_exactly(): void
    {
        // Pixelforge docs /v1/usage example: 41 text, 3300 output, 2950 reasoning tokens = "0.169080000".
        $cost = CostCalculator::cost(new TokenUsage(41, 0, 3300, 2950), $this->rates());

        $this->assertTrue($cost->equals(Money::ofUsd('0.169080000')));
    }

    /**
     * @return iterable<string, array{string, ImageSize, ImageQuality, int, int, int, int}>
     */
    public static function quoteCases(): iterable
    {
        yield 'empty prompt' => ['', ImageSize::Square, ImageQuality::Low, 0, 0, 0, 250];
        yield 'one char rounds up' => ['a', ImageSize::Square, ImageQuality::Medium, 0, 1, 2, 1100];
        yield 'exact multiple of 4' => ['abcd', ImageSize::Portrait, ImageQuality::High, 1, 1, 2, 4500];
        yield 'unicode counts code points' => ['🎨🎨🎨🎨🎨', ImageSize::Square, ImageQuality::Low, 0, 2, 3, 250];
        yield 'four references' => [str_repeat('x', 4000), ImageSize::Landscape, ImageQuality::Medium, 4, 1000, 1150, 1100];
    }

    #[DataProvider('quoteCases')]
    public function test_quote_token_estimates(
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        int $references,
        int $expectedText,
        int $maxText,
        int $expectedReasoning,
    ): void {
        $spec = new GenerationSpec($prompt, $size, $quality, array_fill(0, $references, 'https://example.com/r.png'));

        $quote = QuoteCalculator::quote($spec, $this->schedule(), Markup::of('1.25'));

        $this->assertSame($expectedText, $quote->expectedTokens->inputText);
        $this->assertSame($maxText, $quote->maxTokens->inputText);
        $this->assertSame($expectedReasoning, $quote->expectedTokens->reasoning);
        $this->assertSame($references * 765, $quote->maxTokens->inputImage);
        $this->assertTrue($quote->maxCharge->isGreaterThanOrEqualTo($quote->expectedCharge));
    }

    public function test_max_charge_covers_any_outcome_within_the_documented_variance(): void
    {
        $spec = new GenerationSpec(str_repeat('z', 999), ImageSize::Portrait, ImageQuality::High);
        $quote = QuoteCalculator::quote($spec, $this->schedule(), Markup::of('1.25'));

        $worst = new TokenUsage((int) ceil(250 * 1.15), 0, 6450, 8000);

        $this->assertTrue($quote->maxCost->isGreaterThanOrEqualTo(CostCalculator::cost($worst, $this->rates())));
    }

    public function test_markup_is_exact_for_provider_precision(): void
    {
        $this->assertSame(1250, Markup::of('1.25')->apply(Money::ofUsd('0.000000001'))->picos);
    }

    public function test_inexact_markup_rounds_up_never_undercharging(): void
    {
        $this->assertSame(2, Markup::of('1.333')->apply(Money::ofPicos(1))->picos);
    }

    public function test_markup_below_cost_is_rejected(): void
    {
        $this->expectException(PricingFailure::class);

        Markup::of('0.99');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function malformedRates(): iterable
    {
        yield 'float rate loses precision' => [['input_text_tokens' => 5.0, 'input_image_tokens' => '10', 'output_tokens' => '40', 'reasoning_tokens' => '12.5']];
        yield 'missing key' => [['input_text_tokens' => '5', 'input_image_tokens' => '10', 'output_tokens' => '40']];
        yield 'not a number' => [['input_text_tokens' => 'five', 'input_image_tokens' => '10', 'output_tokens' => '40', 'reasoning_tokens' => '12.5']];
        yield 'negative' => [['input_text_tokens' => '-5', 'input_image_tokens' => '10', 'output_tokens' => '40', 'reasoning_tokens' => '12.5']];
    }

    /**
     * @param  array<string, mixed>  $rates
     */
    #[DataProvider('malformedRates')]
    public function test_malformed_rates_are_rejected(array $rates): void
    {
        $this->expectException(PricingFailure::class);

        TokenRates::fromArray($rates);
    }

    public function test_malformed_pricing_schedule_is_rejected(): void
    {
        $payload = PixelforgeFixtures::pricing();
        unset($payload['tokens']['output']['high']);

        $this->expectException(PricingFailure::class);

        PricingSchedule::fromProviderPayload($payload);
    }

    private function schedule(): PricingSchedule
    {
        return PricingSchedule::fromProviderPayload(PixelforgeFixtures::pricing());
    }

    private function rates(): TokenRates
    {
        return $this->schedule()->rates;
    }
}
