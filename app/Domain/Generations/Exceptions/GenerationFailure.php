<?php

declare(strict_types=1);

namespace App\Domain\Generations\Exceptions;

use RuntimeException;

final class GenerationFailure extends RuntimeException
{
    public static function becauseSucceededWithoutUsage(string $providerId): self
    {
        return new self("Provider reported {$providerId} succeeded without usage; cannot price it.");
    }

    public static function becauseMalformedWebhook(string $reason): self
    {
        return new self("Malformed Pixelforge webhook: {$reason}");
    }
}
