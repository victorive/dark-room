<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Billing\LedgerEntryType;
use App\Domain\Billing\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only: rows are inserted by App\Domain\Billing\Ledger and never updated or deleted.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $generation_id
 * @property LedgerEntryType $type
 * @property int $amount_picos
 * @property-read Money $amount
 * @property string|null $idempotency_key
 * @property CarbonImmutable $created_at
 */
final class LedgerEntry extends Model
{
    public const null UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LedgerEntryType::class,
            'amount_picos' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return Attribute<Money, Money>
     */
    protected function amount(): Attribute
    {
        return MoneyAttribute::required('amount_picos');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
