<?php

declare(strict_types=1);

namespace App\Domain\Generations;

use App\Integrations\Pixelforge\PixelforgeClient;
use App\Integrations\Pixelforge\PixelforgeErrorCode;
use App\Integrations\Pixelforge\PixelforgeException;
use App\Models\Generation;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Psr\Log\LoggerInterface;

/**
 * Re-sends deferred submissions and polls generations whose webhooks never arrived.
 */
final readonly class GenerationReconciler
{
    /** A pending row younger than this may still be inside its submitting request. */
    private const int INFLIGHT_GRACE_SECONDS = 60;

    public const string HEARTBEAT_KEY = 'reconciler.last_run';

    public function __construct(
        private PixelforgeClient $client,
        private GenerationSubmitter $submitter,
        private GenerationStateApplier $applier,
        private Config $config,
        private Cache $cache,
        private LoggerInterface $log,
    ) {}

    /**
     * @return array{submitted: int, polled: int}
     */
    public function run(): array
    {
        $budget = (int) $this->config->get('pixelforge.reconcile.max_requests_per_run');

        $submitted = $this->resubmitDue($budget);
        $polled = $this->pollStale($budget - $submitted);

        $this->cache->forever(self::HEARTBEAT_KEY, [
            'ran_at' => now()->toIso8601String(),
            'submitted' => $submitted,
            'polled' => $polled,
        ]);

        return ['submitted' => $submitted, 'polled' => $polled];
    }

    private function resubmitDue(int $budget): int
    {
        if ($budget <= 0) {
            return 0;
        }

        $due = Generation::query()
            ->where('status', GenerationStatus::PendingSubmission)
            ->where(fn ($query) => $query
                ->where('next_attempt_at', '<=', now())
                ->orWhere(fn ($query) => $query
                    ->whereNull('next_attempt_at')
                    ->where('created_at', '<=', now()->subSeconds(self::INFLIGHT_GRACE_SECONDS))))
            ->oldest()
            ->limit($budget)
            ->get();

        foreach ($due as $generation) {
            $this->submitter->attempt($generation);
        }

        return $due->count();
    }

    private function pollStale(int $budget): int
    {
        if ($budget <= 0) {
            return 0;
        }

        $staleBefore = now()->subSeconds((int) $this->config->get('pixelforge.reconcile.stale_after_seconds'));

        $stale = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('provider_id')
            ->whereRaw('COALESCE(last_polled_at, submitted_at, created_at) <= ?', [$staleBefore])
            ->oldest()
            ->limit($budget)
            ->get();

        $polled = 0;

        foreach ($stale as $generation) {
            $polled++;
            Generation::query()->whereKey($generation->id)->update(['last_polled_at' => now()]);

            try {
                $this->applier->apply($generation->id, $this->client->getGeneration((string) $generation->provider_id));
            } catch (PixelforgeException $e) {
                $this->log->warning('Polling Pixelforge failed.', ['generation_id' => $generation->id, 'error' => $e->getMessage()]);

                if ($e->errorCode === PixelforgeErrorCode::RateLimitExceeded) {
                    break;
                }
            }
        }

        return $polled;
    }
}
