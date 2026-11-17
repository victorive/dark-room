<?php

declare(strict_types=1);

namespace App\Domain\Generations;

use App\Domain\Generations\Exceptions\GenerationFailure;
use App\Integrations\Pixelforge\ProviderGeneration;
use App\Models\Generation;
use Illuminate\Database\ConnectionInterface;
use JsonException;
use Psr\Log\LoggerInterface;

/**
 * Applies one verified webhook exactly once. The event id is recorded in the same transaction as
 * the state change, so a failed apply rolls it back and the provider's retry gets a clean second chance.
 */
final readonly class WebhookProcessor
{
    public function __construct(
        private ConnectionInterface $db,
        private GenerationStateApplier $applier,
        private LoggerInterface $log,
    ) {}

    public function process(string $rawBody): WebhookOutcome
    {
        try {
            $event = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw GenerationFailure::becauseMalformedWebhook('body is not JSON');
        }

        if (! is_array($event) || ! is_string($event['id'] ?? null) || ! is_string($event['type'] ?? null)) {
            throw GenerationFailure::becauseMalformedWebhook('missing id or type');
        }

        $object = $event['data']['object'] ?? null;
        $snapshot = str_starts_with($event['type'], 'generation.') && is_array($object)
            ? ProviderGeneration::fromPayload($object)
            : null;

        return $this->db->transaction(function () use ($event, $snapshot, $rawBody): WebhookOutcome {
            $recorded = $this->db->table('webhook_events')->insertOrIgnore([
                'id' => $event['id'],
                'type' => $event['type'],
                'provider_generation_id' => $snapshot?->id,
                'payload' => $rawBody,
                'received_at' => now(),
            ]);

            if ($recorded === 0) {
                $this->db->table('webhook_events')->where('id', $event['id'])->update([
                    'delivery_count' => $this->db->raw('delivery_count + 1'),
                    'last_delivered_at' => now(),
                ]);

                return WebhookOutcome::Duplicate;
            }

            if ($snapshot === null) {
                return WebhookOutcome::Ignored; // ping, or an event type we do not act on
            }

            $generationId = $this->locate($snapshot);

            if ($generationId === null) {
                $this->log->info('Pixelforge webhook for an unknown generation.', ['event_id' => $event['id'], 'provider_id' => $snapshot->id]);

                return WebhookOutcome::Ignored;
            }

            $this->applier->apply($generationId, $snapshot);

            return WebhookOutcome::Applied;
        });
    }

    private function locate(ProviderGeneration $snapshot): ?string
    {
        $byMetadata = $snapshot->metadata['generation_id'] ?? null;

        if ($byMetadata !== null && Generation::query()->whereKey($byMetadata)->exists()) {
            return $byMetadata;
        }

        $byProviderId = Generation::query()->where('provider_id', $snapshot->id)->value('id');

        return is_string($byProviderId) ? $byProviderId : null;
    }
}
