<?php

declare(strict_types=1);

namespace App\Domain\Operations;

use App\Domain\Billing\LedgerVerifier;
use App\Domain\Generations\GenerationReconciler;
use App\Domain\Generations\GenerationStatus;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

final readonly class OperationsSnapshot
{
    public const int STUCK_AFTER_MINUTES = 10;

    private const int HEARTBEAT_STALE_SECONDS = 180;

    public function __construct(private Cache $cache, private WebhookRejections $rejections) {}

    /**
     * @return array<string, mixed>
     */
    public function capture(): array
    {
        $now = CarbonImmutable::now();

        $inFlight = Generation::query()
            ->inFlight()
            ->with('user:id,email')
            ->oldest()
            ->limit(50)
            ->get()
            ->map(fn (Generation $generation): array => [
                'id' => $generation->id,
                'user' => $generation->user?->email,
                'status' => $generation->status->value,
                'age_seconds' => (int) $generation->created_at->diffInSeconds($now),
                'stuck' => $generation->created_at->lt($now->subMinutes(self::STUCK_AFTER_MINUTES)),
                'attempts' => $generation->submit_attempts,
                'next_attempt_at' => $generation->next_attempt_at?->toIso8601String(),
                'last_error' => $generation->error_code,
            ])
            ->all();

        $since = $now->subDay();
        $deliveries = WebhookEvent::query()->where('received_at', '>=', $since);

        /** @var array{ran_at: string, submitted: int, polled: int}|null $heartbeat */
        $heartbeat = $this->cache->get(GenerationReconciler::HEARTBEAT_KEY);
        /** @var array{checked_at: string, breaches: list<string>}|null $verification */
        $verification = $this->cache->get(LedgerVerifier::RESULT_KEY);

        return [
            'in_flight' => $inFlight,
            'stuck_count' => count(array_filter($inFlight, fn (array $row): bool => $row['stuck'])),
            'outcomes_24h' => [
                'succeeded' => Generation::query()->where('status', GenerationStatus::Succeeded)->where('completed_at', '>=', $since)->count(),
                'failed' => Generation::query()->where('status', GenerationStatus::Failed)->where('completed_at', '>=', $since)->count(),
                'rejected' => Generation::query()->where('status', GenerationStatus::Rejected)->where('completed_at', '>=', $since)->count(),
            ],
            'webhooks_24h' => [
                'events' => (clone $deliveries)->count(),
                'rejected' => $this->rejections->last24Hours(),
                'duplicate_deliveries' => (int) (clone $deliveries)->sum($deliveries->raw('delivery_count - 1')),
            ],
            'recent_events' => WebhookEvent::query()
                ->latest('received_at')
                ->limit(25)
                ->get(['id', 'type', 'provider_generation_id', 'received_at', 'delivery_count', 'last_delivered_at'])
                ->map(fn (WebhookEvent $event): array => [
                    'id' => $event->id,
                    'type' => $event->type,
                    'provider_generation_id' => $event->provider_generation_id,
                    'received_at' => $event->received_at->toIso8601String(),
                    'deliveries' => $event->delivery_count,
                ])
                ->all(),
            'reconciler' => $heartbeat === null ? null : [
                ...$heartbeat,
                'stale' => CarbonImmutable::parse($heartbeat['ran_at'])->lt($now->subSeconds(self::HEARTBEAT_STALE_SECONDS)),
            ],
            'ledger' => $verification,
        ];
    }
}
