<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Billing\Money;
use App\Domain\Generations\Data\GenerationSpec;
use App\Domain\Generations\GenerationStatus;
use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;
use App\Domain\Pricing\TokenRates;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int|null $user_id
 * @property string|null $client_request_id
 * @property string $idempotency_key
 * @property string|null $provider_id
 * @property GenerationStatus $status
 * @property string $prompt
 * @property ImageSize $size
 * @property ImageQuality $quality
 * @property list<string> $reference_images
 * @property array<string, string> $rates
 * @property string $markup
 * @property int $estimated_cost_picos
 * @property int $estimated_charge_picos
 * @property int $max_charge_picos
 * @property int|null $provider_cost_picos
 * @property int|null $charge_picos
 * @property array<string, int>|null $usage
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $submit_attempts
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $last_polled_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Money $estimatedCost
 * @property-read Money $estimatedCharge
 * @property-read Money $maxCharge
 * @property-read Money|null $providerCost
 * @property-read Money|null $charge
 */
final class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUlids;

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'submit_attempts' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'size' => ImageSize::class,
            'quality' => ImageQuality::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'usage' => 'array',
            'estimated_cost_picos' => 'integer',
            'estimated_charge_picos' => 'integer',
            'max_charge_picos' => 'integer',
            'provider_cost_picos' => 'integer',
            'charge_picos' => 'integer',
            'submit_attempts' => 'integer',
            'image_url_expires_at' => 'immutable_datetime',
            'next_attempt_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'last_polled_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function spec(): GenerationSpec
    {
        return new GenerationSpec($this->prompt, $this->size, $this->quality, $this->reference_images);
    }

    public function tokenRates(): TokenRates
    {
        return TokenRates::fromArray($this->rates);
    }

    public function imageIsAvailable(): bool
    {
        return $this->image_url !== null
            && ($this->image_url_expires_at === null || $this->image_url_expires_at->isFuture());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeInFlight(Builder $query): void
    {
        $query->whereIn('status', GenerationStatus::inFlight());
    }

    /**
     * @return Attribute<Money, Money>
     */
    protected function estimatedCost(): Attribute
    {
        return MoneyAttribute::required('estimated_cost_picos');
    }

    /**
     * @return Attribute<Money, Money>
     */
    protected function estimatedCharge(): Attribute
    {
        return MoneyAttribute::required('estimated_charge_picos');
    }

    /**
     * @return Attribute<Money, Money>
     */
    protected function maxCharge(): Attribute
    {
        return MoneyAttribute::required('max_charge_picos');
    }

    /**
     * @return Attribute<Money|null, Money|null>
     */
    protected function providerCost(): Attribute
    {
        return MoneyAttribute::nullable('provider_cost_picos');
    }

    /**
     * @return Attribute<Money|null, Money|null>
     */
    protected function charge(): Attribute
    {
        return MoneyAttribute::nullable('charge_picos');
    }
}
