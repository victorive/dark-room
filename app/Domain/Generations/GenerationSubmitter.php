<?php

declare(strict_types=1);

namespace App\Domain\Generations;

use App\Domain\Billing\Exceptions\BillingFailure;
use App\Domain\Billing\Ledger;
use App\Domain\Generations\Data\GenerationSpec;
use App\Domain\Pricing\CurrentPricing;
use App\Domain\Pricing\Markup;
use App\Domain\Pricing\Quote;
use App\Domain\Pricing\QuoteCalculator;
use App\Integrations\Pixelforge\PixelforgeClient;
use App\Integrations\Pixelforge\PixelforgeErrorCode;
use App\Integrations\Pixelforge\PixelforgeException;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use LogicException;
use Psr\Log\LoggerInterface;

final readonly class GenerationSubmitter
{
    /** We stopped retrying without knowing whether the provider accepted it. */
    public const string ERROR_ABANDONED = 'submission_abandoned';

    public function __construct(
        private PixelforgeClient $client,
        private CurrentPricing $pricing,
        private Markup $markup,
        private Ledger $ledger,
        private GenerationStateApplier $applier,
        private ConnectionInterface $db,
        private Config $config,
        private LoggerInterface $log,
    ) {}

    public function quote(GenerationSpec $spec): Quote
    {
        return QuoteCalculator::quote($spec, $this->pricing->schedule(), $this->markup);
    }

    /**
     * @throws BillingFailure when the user cannot afford the maximum charge
     * @throws PixelforgeException when the price list cannot be fetched (nothing is created)
     */
    public function submit(User $user, GenerationSpec $spec, ?string $requestId = null): Generation
    {
        return $this->attempt($this->open($user, $spec, $requestId ?? (string) Str::uuid()), allowInlineRetry: true);
    }

    /**
     * Commits the generation and its hold without calling Pixelforge; the caller sends it after the
     * response. The same $requestId always returns the same generation, so a retry never holds twice.
     *
     * @throws BillingFailure when the user cannot afford the maximum charge
     * @throws PixelforgeException when the price list cannot be fetched (nothing is created)
     */
    public function open(User $user, GenerationSpec $spec, string $requestId): Generation
    {
        $existing = $this->findByRequestId($user, $requestId);

        if ($existing !== null) {
            return $existing;
        }

        $quote = $this->quote($spec);

        try {
            return $this->create($user, $spec, $quote, $requestId);
        } catch (UniqueConstraintViolationException) {
            return $this->findByRequestId($user, $requestId) ?? throw new LogicException('Duplicate request id without a generation.');
        }
    }

    private function findByRequestId(User $user, string $requestId): ?Generation
    {
        return Generation::query()->where('user_id', $user->id)->where('client_request_id', $requestId)->first();
    }

    private function create(User $user, GenerationSpec $spec, Quote $quote, string $requestId): Generation
    {
        return $this->db->transaction(function () use ($user, $spec, $quote, $requestId): Generation {
            $generation = new Generation;
            $generation->user_id = $user->id;
            $generation->client_request_id = $requestId;
            $generation->idempotency_key = (string) Str::uuid();
            $generation->status = GenerationStatus::PendingSubmission;
            $generation->prompt = $spec->prompt;
            $generation->size = $spec->size;
            $generation->quality = $spec->quality;
            $generation->reference_images = $spec->referenceImages;
            $generation->rates = $quote->rates->toArray();
            $generation->markup = (string) $this->markup->factor;
            $generation->estimated_cost_picos = $quote->expectedCost->picos;
            $generation->estimated_charge_picos = $quote->expectedCharge->picos;
            $generation->max_charge_picos = $quote->maxCharge->picos;
            $generation->save();

            $this->ledger->hold($generation, $quote->maxCharge);

            return $generation;
        });
    }

    public function attempt(Generation $generation, bool $allowInlineRetry = false): Generation
    {
        try {
            $snapshot = $this->client->createGeneration($generation->spec(), $generation->idempotency_key, [
                'generation_id' => $generation->id,
                'user_id' => (string) $generation->user_id,
            ]);
        } catch (PixelforgeException $e) {
            if ($allowInlineRetry && $this->worthWaitingFor($e)) {
                Sleep::for((int) $e->retryAfterSeconds)->seconds();

                return $this->attempt($generation, allowInlineRetry: false);
            }

            return $e->isTransient() ? $this->defer($generation, $e) : $this->reject($generation, $e);
        }

        return $this->applier->apply($generation->id, $snapshot) ?? $generation;
    }

    private function worthWaitingFor(PixelforgeException $e): bool
    {
        return $e->isTransient()
            && $e->retryAfterSeconds !== null
            && $e->retryAfterSeconds <= (int) $this->config->get('pixelforge.http.max_inline_retry_after');
    }

    private function defer(Generation $generation, PixelforgeException $e): Generation
    {
        return $this->whilePending($generation, function (Generation $locked) use ($e): void {
            $locked->submit_attempts++;
            $locked->error_code = $e->errorCode->value;
            $locked->error_message = $e->errorCode->userMessage();

            $maxAttempts = (int) $this->config->get('pixelforge.submission.max_attempts');
            $giveUpAt = $locked->created_at->addMinutes((int) $this->config->get('pixelforge.submission.give_up_after_minutes'));

            if ($locked->submit_attempts >= $maxAttempts || now()->greaterThanOrEqualTo($giveUpAt)) {
                $this->log->warning('Giving up on Pixelforge submission.', ['generation_id' => $locked->id, 'last_error' => $e->getMessage()]);
                $this->close($locked, self::ERROR_ABANDONED, 'We couldn’t start this image, so it was cancelled. You were not charged.');

                return;
            }

            $backoff = min(60, 5 * (2 ** ($locked->submit_attempts - 1)));
            $locked->next_attempt_at = now()->addSeconds(max($e->retryAfterSeconds ?? 0, $backoff));
        });
    }

    private function reject(Generation $generation, PixelforgeException $e): Generation
    {
        if ($e->errorCode === PixelforgeErrorCode::InvalidApiKey) {
            $this->log->critical('Pixelforge rejected our API key.', ['generation_id' => $generation->id]);
        }

        return $this->whilePending($generation, fn (Generation $locked) => $this->close($locked, $e->errorCode->value, $e->errorCode->userMessage()));
    }

    private function close(Generation $generation, string $errorCode, string $message): void
    {
        $generation->status = GenerationStatus::Rejected;
        $generation->error_code = $errorCode;
        $generation->error_message = $message;
        $generation->next_attempt_at = null;
        $generation->completed_at = now();

        $this->ledger->releaseHold($generation);
    }

    /**
     * Runs $change under the row lock only while the generation is still waiting to be submitted.
     *
     * @param  callable(Generation): void  $change
     */
    private function whilePending(Generation $generation, callable $change): Generation
    {
        return $this->db->transaction(function () use ($generation, $change): Generation {
            $locked = Generation::query()->whereKey($generation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === GenerationStatus::PendingSubmission) {
                $change($locked);
                $locked->save();
            }

            return $locked;
        });
    }
}
