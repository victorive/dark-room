<?php

declare(strict_types=1);

namespace App\Integrations\Pixelforge;

use App\Domain\Generations\GenerationStatus;
use App\Domain\Pricing\TokenRates;
use App\Domain\Pricing\TokenUsage;
use Carbon\CarbonImmutable;

final readonly class ProviderGeneration
{
    /**
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $id,
        public GenerationStatus $status,
        public array $metadata,
        public ?TokenRates $rates,
        public ?TokenUsage $usage,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public static function fromPayload(array $payload): self
    {
        $id = $payload['id'] ?? null;
        $status = is_string($payload['status'] ?? null) ? GenerationStatus::tryFrom($payload['status']) : null;

        if (! is_string($id) || ! in_array($status, [GenerationStatus::Queued, GenerationStatus::Processing, GenerationStatus::Succeeded, GenerationStatus::Failed], true)) {
            throw PixelforgeException::becauseMalformedResponse('generation id/status');
        }

        $metadata = [];
        foreach (is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [] as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $metadata[$key] = $value;
            }
        }

        $error = is_array($payload['error'] ?? null) ? $payload['error'] : [];

        return new self(
            id: $id,
            status: $status,
            metadata: $metadata,
            rates: is_array($payload['rates'] ?? null) ? TokenRates::fromArray($payload['rates']) : null,
            usage: is_array($payload['usage'] ?? null) ? TokenUsage::fromArray($payload['usage']) : null,
            imageUrl: self::url($payload, 'image_url'),
            imageUrlExpiresAt: self::time($payload, 'image_url_expires_at'),
            errorCode: self::string($error, 'code'),
            errorMessage: self::string($error, 'message'),
            startedAt: self::time($payload, 'started_at'),
            completedAt: self::time($payload, 'completed_at'),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function string(array $data, string $key): ?string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : null;
    }

    /**
     * Provider URLs end up in <img src> and <a href>, so only allow web schemes.
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function url(array $data, string $key): ?string
    {
        $value = self::string($data, $key);

        if ($value === null) {
            return null;
        }

        $scheme = parse_url($value, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true) ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function time(array $data, string $key): ?CarbonImmutable
    {
        $value = self::string($data, $key);

        return $value === null ? null : CarbonImmutable::parse($value)->utc();
    }
}
