<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Integrations\Pixelforge\PixelforgeClient;
use Illuminate\Cache\Repository as Cache;

final readonly class CurrentPricing
{
    private const string CACHE_KEY = 'pixelforge.pricing.v1';

    public function __construct(
        private PixelforgeClient $client,
        private Cache $cache,
        private int $ttlSeconds,
    ) {}

    public function forget(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }

    public function schedule(): PricingSchedule
    {
        /** @var array<array-key, mixed> $payload */
        $payload = $this->cache->flexible(
            self::CACHE_KEY,
            [$this->ttlSeconds, $this->ttlSeconds * 2],
            fn (): array => $this->client->pricing(),
        );

        return PricingSchedule::fromProviderPayload($payload);
    }
}
