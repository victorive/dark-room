<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use App\Domain\Billing\Money;
use RuntimeException;

final class BillingFailure extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?Money $available = null,
        public readonly ?Money $required = null,
    ) {
        parent::__construct($message);
    }

    public static function becauseInsufficientFunds(Money $available, Money $required): self
    {
        return new self(
            sprintf('Insufficient credit: %s available, up to %s required.', $available->format(4), $required->format(4)),
            $available,
            $required,
        );
    }

    public static function becauseNonPositiveTopUp(Money $amount): self
    {
        return new self("A top-up must be positive, got {$amount}.");
    }

    public static function becauseUserMissing(int $userId): self
    {
        return new self("User {$userId} does not exist.");
    }
}
