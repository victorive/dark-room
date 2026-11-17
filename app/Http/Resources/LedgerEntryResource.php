<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LedgerEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * @mixin LedgerEntry
 */
final class LedgerEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var LedgerEntry $entry */
        $entry = $this->resource;

        return [
            'id' => $entry->id,
            'type' => $entry->type->value,
            'label' => $entry->type->label(),
            'amount' => MoneyFormat::amount($entry->amount),
            'is_credit' => ! $entry->amount->isNegative(),
            'generation_prompt' => $entry->relationLoaded('generation') && $entry->generation !== null
                ? Str::limit($entry->generation->prompt, 60)
                : null,
            'created_at' => $entry->created_at->toIso8601String(),
        ];
    }
}
