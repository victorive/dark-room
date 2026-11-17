<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

final class TopUpRequest extends FormRequest
{
    public const array PACKS = [500, 1000, 2000];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount_cents' => ['required', 'integer', 'in:'.implode(',', self::PACKS)],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
