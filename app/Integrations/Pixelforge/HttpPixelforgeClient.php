<?php

declare(strict_types=1);

namespace App\Integrations\Pixelforge;

use App\Domain\Billing\Money;
use App\Domain\Generations\Data\GenerationSpec;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * One HTTP call per method, no retries: retry policy belongs to the callers.
 */
final readonly class HttpPixelforgeClient implements PixelforgeClient
{
    public function __construct(
        private Factory $http,
        private string $baseUrl,
        private ?string $apiKey,
        private int $connectTimeoutSeconds,
        private int $timeoutSeconds,
    ) {}

    public function createGeneration(GenerationSpec $spec, string $idempotencyKey, array $metadata): ProviderGeneration
    {
        $body = [
            'prompt' => $spec->prompt,
            'size' => $spec->size->value,
            'quality' => $spec->quality->value,
            'metadata' => (object) $metadata,
        ];

        if ($spec->referenceImages !== []) {
            $body['reference_images'] = $spec->referenceImages;
        }

        $response = $this->send(fn (PendingRequest $request) => $request
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->post('generations', $body));

        return ProviderGeneration::fromPayload($this->json($response));
    }

    public function getGeneration(string $providerId): ProviderGeneration
    {
        $response = $this->send(fn (PendingRequest $request) => $request->get('generations/'.rawurlencode($providerId)));

        return ProviderGeneration::fromPayload($this->json($response));
    }

    public function pricing(): array
    {
        return $this->json($this->send(fn (PendingRequest $request) => $request->get('pricing'), authenticated: false));
    }

    public function usage(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $response = $this->send(fn (PendingRequest $request) => $request->get('usage', [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ]));

        $days = [];

        foreach ((array) ($this->json($response)['data'] ?? []) as $row) {
            if (! is_array($row) || ! is_string($row['date'] ?? null) || ! is_int($row['generations'] ?? null) || ! is_string($row['cost_usd'] ?? null)) {
                throw PixelforgeException::becauseMalformedResponse('usage row');
            }

            try {
                $cost = Money::ofUsd($row['cost_usd']);
            } catch (MathException) {
                throw PixelforgeException::becauseMalformedResponse('usage cost_usd');
            }

            $days[] = new UsageDay($row['date'], $row['generations'], $cost);
        }

        return $days;
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(callable $call, bool $authenticated = true): Response
    {
        $request = $this->http
            ->baseUrl(rtrim($this->baseUrl, '/').'/')
            ->acceptJson()
            ->asJson()
            ->connectTimeout($this->connectTimeoutSeconds)
            ->timeout($this->timeoutSeconds);

        if ($authenticated) {
            if ($this->apiKey === null || $this->apiKey === '') {
                throw PixelforgeException::becauseNotConfigured();
            }

            $request = $request->withToken($this->apiKey);
        }

        try {
            $response = $call($request);
        } catch (ConnectionException $e) {
            throw PixelforgeException::becauseUnreachable($e);
        }

        if (! $response->successful()) {
            throw PixelforgeException::fromResponse($response);
        }

        return $response;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(Response $response): array
    {
        $data = $response->json();

        if (! is_array($data)) {
            throw PixelforgeException::becauseMalformedResponse('body is not a JSON object');
        }

        return $data;
    }
}
