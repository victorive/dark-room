<?php

declare(strict_types=1);

namespace App\Http\Requests\Generations;

use Illuminate\Foundation\Http\FormRequest;

final class StoreGenerationRequest extends FormRequest
{
    use GenerationRules;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...$this->generationRules(promptRequired: true), 'request_id' => ['required', 'uuid']];
    }
}
