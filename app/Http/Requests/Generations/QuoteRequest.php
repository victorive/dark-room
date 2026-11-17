<?php

declare(strict_types=1);

namespace App\Http\Requests\Generations;

use Illuminate\Foundation\Http\FormRequest;

final class QuoteRequest extends FormRequest
{
    use GenerationRules;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->generationRules(promptRequired: false);
    }
}
