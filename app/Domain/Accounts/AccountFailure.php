<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

use RuntimeException;

final class AccountFailure extends RuntimeException
{
    public static function becauseLastAdmin(): self
    {
        return new self('Refusing to demote the last admin.');
    }
}
