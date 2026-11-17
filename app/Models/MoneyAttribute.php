<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Billing\Money;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * A separate class on purpose: Eloquent treats any model method returning Attribute as an accessor.
 */
final class MoneyAttribute
{
    /**
     * @return Attribute<Money, Money>
     */
    public static function required(string $column): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): Money => Money::ofPicos((int) ($attributes[$column] ?? 0)),
            set: fn (Money $money): array => [$column => $money->picos],
        );
    }

    /**
     * @return Attribute<Money|null, Money|null>
     */
    public static function nullable(string $column): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes) use ($column): ?Money {
                $picos = $attributes[$column] ?? null;

                return $picos === null ? null : Money::ofPicos((int) $picos);
            },
            set: fn (?Money $money): array => [$column => $money?->picos],
        );
    }
}
