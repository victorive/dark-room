<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Pricing\Exceptions\PricingFailure;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

final readonly class TokenRates
{
    public function __construct(
        public BigDecimal $inputText,
        public BigDecimal $inputImage,
        public BigDecimal $output,
        public BigDecimal $reasoning,
    ) {}

    /**
     * @param  array<array-key, mixed>  $rates  the provider's `rates` object
     */
    public static function fromArray(array $rates): self
    {
        return new self(
            inputText: self::rate($rates, 'input_text_tokens'),
            inputImage: self::rate($rates, 'input_image_tokens'),
            output: self::rate($rates, 'output_tokens'),
            reasoning: self::rate($rates, 'reasoning_tokens'),
        );
    }

    public function equals(self $other): bool
    {
        return $this->inputText->isEqualTo($other->inputText)
            && $this->inputImage->isEqualTo($other->inputImage)
            && $this->output->isEqualTo($other->output)
            && $this->reasoning->isEqualTo($other->reasoning);
    }

    /**
     * @return array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => (string) $this->inputText,
            'input_image_tokens' => (string) $this->inputImage,
            'output_tokens' => (string) $this->output,
            'reasoning_tokens' => (string) $this->reasoning,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $rates
     */
    private static function rate(array $rates, string $key): BigDecimal
    {
        $value = $rates[$key] ?? null;

        // Rates arrive as decimal strings; integers are accepted, floats never (precision).
        if (! is_string($value) && ! is_int($value)) {
            throw PricingFailure::becauseMalformed("rates.{$key}", $value);
        }

        try {
            $rate = BigDecimal::of($value);
        } catch (MathException) {
            throw PricingFailure::becauseMalformed("rates.{$key}", $value);
        }

        if ($rate->isNegative()) {
            throw PricingFailure::becauseMalformed("rates.{$key}", $value);
        }

        return $rate;
    }
}
