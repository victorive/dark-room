<?php

declare(strict_types=1);

namespace App\Domain\Billing;

enum LedgerEntryType: string
{
    case TopUp = 'top_up';
    case Hold = 'hold';
    case HoldRelease = 'hold_release';
    case Charge = 'charge';

    public function label(): string
    {
        return match ($this) {
            self::TopUp => 'Credits purchased',
            self::Hold => 'Held for generation',
            self::HoldRelease => 'Hold released',
            self::Charge => 'Generation charge',
        };
    }
}
