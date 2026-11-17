<?php

declare(strict_types=1);

namespace App\Domain\Generations;

use App\Domain\Billing\Ledger;
use App\Domain\Generations\Exceptions\GenerationFailure;
use App\Domain\Pricing\CostCalculator;
use App\Domain\Pricing\CurrentPricing;
use App\Domain\Pricing\Markup;
use App\Integrations\Pixelforge\ProviderGeneration;
use App\Models\Generation;
use Illuminate\Database\ConnectionInterface;
use Psr\Log\LoggerInterface;

/**
 * The only place a provider snapshot (POST response, webhook, poll) changes a generation.
 * Under a row lock it moves status forward only, never touches a terminal generation, and settles
 * money once, so duplicate and out-of-order snapshots are harmless.
 */
final readonly class GenerationStateApplier
{
    public function __construct(
        private ConnectionInterface $db,
        private Ledger $ledger,
        private CurrentPricing $pricing,
        private LoggerInterface $log,
    ) {}

    public function apply(string $generationId, ProviderGeneration $snapshot): ?Generation
    {
        return $this->db->transaction(function () use ($generationId, $snapshot): ?Generation {
            $generation = Generation::query()->whereKey($generationId)->lockForUpdate()->first();

            if ($generation === null) {
                return null;
            }

            if ($generation->provider_id !== null && $generation->provider_id !== $snapshot->id) {
                $this->log->warning('Pixelforge snapshot does not match generation; ignored.', [
                    'generation_id' => $generation->id,
                    'provider_id' => $generation->provider_id,
                    'snapshot_id' => $snapshot->id,
                ]);

                return $generation;
            }

            if ($generation->provider_id === null) {
                $generation->provider_id = $snapshot->id;
                $generation->submitted_at ??= now();
            }

            $generation->started_at ??= $snapshot->startedAt;

            if ($this->mayTransition($generation, $snapshot->status)) {
                $this->transition($generation, $snapshot);
            } elseif ($snapshot->status === $generation->status && $snapshot->imageUrl !== null) {
                $generation->image_url = $snapshot->imageUrl;
                $generation->image_url_expires_at = $snapshot->imageUrlExpiresAt;
            }

            $generation->save();

            return $generation;
        });
    }

    private function mayTransition(Generation $generation, GenerationStatus $next): bool
    {
        // We gave up without knowing whether the provider accepted it; a provider snapshot proves it did.
        $abandonedButAccepted = $generation->status === GenerationStatus::Rejected
            && $generation->error_code === GenerationSubmitter::ERROR_ABANDONED;

        return $abandonedButAccepted || $generation->status->canAdvanceTo($next);
    }

    private function transition(Generation $generation, ProviderGeneration $snapshot): void
    {
        $generation->status = $snapshot->status;
        $generation->next_attempt_at = null;
        $generation->error_code = null;
        $generation->error_message = null;

        if ($snapshot->rates !== null) {
            $this->detectRateDrift($generation, $snapshot);
            $generation->rates = $snapshot->rates->toArray();
        }

        match ($snapshot->status) {
            GenerationStatus::Succeeded => $this->settleSuccess($generation, $snapshot),
            GenerationStatus::Failed => $this->settleFailure($generation, $snapshot),
            default => null,
        };
    }

    private function detectRateDrift(Generation $generation, ProviderGeneration $snapshot): void
    {
        if ($snapshot->rates === null || $snapshot->rates->equals($generation->tokenRates())) {
            return;
        }

        $this->log->warning('Pixelforge rates differ from the rates this generation was quoted with.', [
            'generation_id' => $generation->id,
            'quoted' => $generation->rates,
            'applied' => $snapshot->rates->toArray(),
        ]);

        $this->pricing->forget();
    }

    private function settleSuccess(Generation $generation, ProviderGeneration $snapshot): void
    {
        if ($snapshot->usage === null) {
            throw GenerationFailure::becauseSucceededWithoutUsage($snapshot->id);
        }

        $cost = CostCalculator::cost($snapshot->usage, $snapshot->rates ?? $generation->tokenRates());
        $charge = Markup::of($generation->markup)->apply($cost);

        $generation->usage = $snapshot->usage->toArray();
        $generation->provider_cost_picos = $cost->picos;
        $generation->charge_picos = $charge->picos;
        $generation->image_url = $snapshot->imageUrl;
        $generation->image_url_expires_at = $snapshot->imageUrlExpiresAt;
        $generation->completed_at = $snapshot->completedAt ?? now();

        if ($charge->picos > $generation->max_charge_picos) {
            $this->log->warning('Actual charge exceeded the held maximum.', [
                'generation_id' => $generation->id,
                'charge_picos' => $charge->picos,
                'max_charge_picos' => $generation->max_charge_picos,
            ]);
        }

        $this->ledger->releaseHold($generation);
        $this->ledger->charge($generation, $charge);
    }

    private function settleFailure(Generation $generation, ProviderGeneration $snapshot): void
    {
        $generation->error_code = $snapshot->errorCode ?? 'generation_failed';
        $generation->error_message = $snapshot->errorMessage;
        $generation->completed_at = $snapshot->completedAt ?? now();

        $this->ledger->releaseHold($generation);
    }
}
