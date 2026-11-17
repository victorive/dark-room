<?php

declare(strict_types=1);

namespace App\Integrations\Pixelforge;

use App\Domain\Billing\Money;

final readonly class UsageDay
{
    public function __construct(
        public string $date,
        public int $generations,
        public Money $cost,
    ) {}
}
