<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;
use App\Domain\Pricing\Exceptions\PricingFailure;
use Brick\Math\BigDecimal;

final readonly class PricingSchedule
{
    /**
     * @param  array<string, array<string, int>>  $outputTokens  quality => size => tokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens  quality => range
     */
    public function __construct(
        public TokenRates $rates,
        public int $charactersPerTextToken,
        public BigDecimal $textTokenVariance,
        public int $tokensPerReferenceImage,
        private array $outputTokens,
        private array $reasoningTokens,
    ) {}

    /**
     * @param  array<array-key, mixed>  $payload  the decoded GET /v1/pricing response
     */
    public static function fromProviderPayload(array $payload): self
    {
        $rates = $payload['rates'] ?? null;
        $tokens = $payload['tokens'] ?? null;

        if (! is_array($rates) || ! is_array($tokens)) {
            throw PricingFailure::becauseMalformed('pricing', $payload);
        }

        $outputTokens = [];
        $reasoningTokens = [];

        foreach (ImageQuality::cases() as $quality) {
            foreach (ImageSize::cases() as $size) {
                $outputTokens[$quality->value][$size->value] = self::nonNegativeInt(
                    $tokens['output'][$quality->value][$size->value] ?? null,
                    "tokens.output.{$quality->value}.{$size->value}",
                );
            }

            $range = $tokens['reasoning'][$quality->value] ?? null;
            $min = self::nonNegativeInt(is_array($range) ? ($range['min'] ?? null) : null, "tokens.reasoning.{$quality->value}.min");
            $max = self::nonNegativeInt(is_array($range) ? ($range['max'] ?? null) : null, "tokens.reasoning.{$quality->value}.max");

            if ($max < $min) {
                throw PricingFailure::becauseMalformed("tokens.reasoning.{$quality->value}", $range);
            }

            $reasoningTokens[$quality->value] = ['min' => $min, 'max' => $max];
        }

        $charsPerToken = self::nonNegativeInt($tokens['characters_per_text_token'] ?? null, 'tokens.characters_per_text_token');

        if ($charsPerToken === 0) {
            throw PricingFailure::becauseMalformed('tokens.characters_per_text_token', 0);
        }

        return new self(
            rates: TokenRates::fromArray($rates),
            charactersPerTextToken: $charsPerToken,
            textTokenVariance: self::decimal($tokens['text_token_variance'] ?? null, 'tokens.text_token_variance'),
            tokensPerReferenceImage: self::nonNegativeInt($tokens['per_reference_image'] ?? null, 'tokens.per_reference_image'),
            outputTokens: $outputTokens,
            reasoningTokens: $reasoningTokens,
        );
    }

    public function outputTokens(ImageQuality $quality, ImageSize $size): int
    {
        return $this->outputTokens[$quality->value][$size->value];
    }

    /**
     * @return array{min: int, max: int}
     */
    public function reasoningRange(ImageQuality $quality): array
    {
        return $this->reasoningTokens[$quality->value];
    }

    private static function nonNegativeInt(mixed $value, string $field): int
    {
        if (! is_int($value) || $value < 0) {
            throw PricingFailure::becauseMalformed($field, $value);
        }

        return $value;
    }

    private static function decimal(mixed $value, string $field): BigDecimal
    {
        // JSON gives 0.15 as a float; its shortest round-trip string ("0.15") is the exact value meant.
        if (is_float($value) || is_int($value) || is_string($value)) {
            $decimal = BigDecimal::of(is_float($value) ? (string) $value : $value);

            if (! $decimal->isNegative()) {
                return $decimal;
            }
        }

        throw PricingFailure::becauseMalformed($field, $value);
    }
}
