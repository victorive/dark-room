<?php

declare(strict_types=1);

namespace App\Integrations\Pixelforge;

use App\Domain\Generations\Data\GenerationSpec;
use Carbon\CarbonImmutable;

interface PixelforgeClient
{
    /**
     * @param  array<string, string>  $metadata  echoed back on the generation and every webhook
     *
     * @throws PixelforgeException
     */
    public function createGeneration(GenerationSpec $spec, string $idempotencyKey, array $metadata): ProviderGeneration;

    /**
     * @throws PixelforgeException
     */
    public function getGeneration(string $providerId): ProviderGeneration;

    /**
     * @return array<array-key, mixed>
     *
     * @throws PixelforgeException
     */
    public function pricing(): array;

    /**
     * @return list<UsageDay>
     *
     * @throws PixelforgeException
     */
    public function usage(CarbonImmutable $startDate, CarbonImmutable $endDate): array;
}
