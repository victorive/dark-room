<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Exceptions;

use RuntimeException;

final class PricingFailure extends RuntimeException
{
    public static function becauseMalformed(string $field, mixed $value): self
    {
        return new self(sprintf('Malformed pricing field "%s": %s', $field, get_debug_type($value)));
    }

    public static function becauseMarkupBelowCost(string $markup): self
    {
        return new self("Markup {$markup} would charge users less than provider cost.");
    }
}
