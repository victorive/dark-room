<?php

declare(strict_types=1);

namespace App\Domain\Operations;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Rejected deliveries are never stored as events, so this hourly counter is what makes a
 * wrong signing secret or a stale clock visible on the Operations page.
 */
final readonly class WebhookRejections
{
    private const int HOURS = 24;

    public function __construct(private Cache $cache) {}

    public function record(): void
    {
        $key = $this->key(CarbonImmutable::now());

        $this->cache->add($key, 0, now()->addHours(self::HOURS + 1));
        $this->cache->increment($key);
    }

    public function last24Hours(): int
    {
        $now = CarbonImmutable::now();
        $total = 0;

        for ($hour = 0; $hour < self::HOURS; $hour++) {
            $total += (int) $this->cache->get($this->key($now->subHours($hour)), 0);
        }

        return $total;
    }

    private function key(CarbonImmutable $at): string
    {
        return 'webhooks:rejected:'.$at->utc()->format('YmdH');
    }
}
