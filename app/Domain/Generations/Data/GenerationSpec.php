<?php

declare(strict_types=1);

namespace App\Domain\Generations\Data;

use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;

final readonly class GenerationSpec
{
    /**
     * @param  list<string>  $referenceImages
     */
    public function __construct(
        public string $prompt,
        public ImageSize $size,
        public ImageQuality $quality,
        public array $referenceImages = [],
    ) {}

    public function promptLength(): int
    {
        return mb_strlen($this->prompt, 'UTF-8');
    }
}
