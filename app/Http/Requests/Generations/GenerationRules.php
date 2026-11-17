<?php

declare(strict_types=1);

namespace App\Http\Requests\Generations;

use App\Domain\Generations\Data\GenerationSpec;
use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;
use Illuminate\Validation\Rule;

trait GenerationRules
{
    /**
     * @return array<string, mixed>
     */
    protected function generationRules(bool $promptRequired): array
    {
        return [
            'prompt' => [$promptRequired ? 'required' : 'nullable', 'string', 'max:4000'],
            'size' => ['required', Rule::enum(ImageSize::class)],
            'quality' => ['required', Rule::enum(ImageQuality::class)],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['required', 'string', 'url:http,https', 'max:2048'],
        ];
    }

    public function toSpec(): GenerationSpec
    {
        /** @var list<string> $references */
        $references = array_values($this->array('reference_images'));

        return new GenerationSpec(
            prompt: (string) $this->string('prompt'),
            size: $this->enum('size', ImageSize::class) ?? ImageSize::Square,
            quality: $this->enum('quality', ImageQuality::class) ?? ImageQuality::Medium,
            referenceImages: $references,
        );
    }
}
