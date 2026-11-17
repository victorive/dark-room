<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Pricing\Exceptions\PricingFailure;

final readonly class TokenUsage
{
    public function __construct(
        public int $inputText,
        public int $inputImage,
        public int $output,
        public int $reasoning,
    ) {}

    /**
     * @param  array<array-key, mixed>  $usage  the provider's `usage` object
     */
    public static function fromArray(array $usage): self
    {
        return new self(
            inputText: self::count($usage, 'input_text_tokens'),
            inputImage: self::count($usage, 'input_image_tokens'),
            output: self::count($usage, 'output_tokens'),
            reasoning: self::count($usage, 'reasoning_tokens'),
        );
    }

    public function total(): int
    {
        return $this->inputText + $this->inputImage + $this->output + $this->reasoning;
    }

    /**
     * @return array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens: int}
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputText,
            'input_image_tokens' => $this->inputImage,
            'output_tokens' => $this->output,
            'reasoning_tokens' => $this->reasoning,
            'total_tokens' => $this->total(),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $usage
     */
    private static function count(array $usage, string $key): int
    {
        $value = $usage[$key] ?? null;

        if (! is_int($value) || $value < 0) {
            throw PricingFailure::becauseMalformed("usage.{$key}", $value);
        }

        return $value;
    }
}
