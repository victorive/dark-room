<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Billing\Money;
use Brick\Math\RoundingMode;

final class MoneyFormat
{
    /**
     * @return array{display: string, exact: string}|null
     */
    public static function amount(?Money $money): ?array
    {
        if ($money === null) {
            return null;
        }

        $exact = $money->isNegative() ? '-$'.$money->negated()->toUsdString() : '$'.$money->toUsdString();

        return ['display' => $money->format(6), 'exact' => $exact];
    }

    public static function balance(Money $money): string
    {
        return $money->format(2, RoundingMode::Floor);
    }
}
