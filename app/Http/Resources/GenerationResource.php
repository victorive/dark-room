<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Generations\GenerationStatus;
use App\Domain\Generations\GenerationSubmitter;
use App\Integrations\Pixelforge\PixelforgeErrorCode;
use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Generation
 */
final class GenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Generation $generation */
        $generation = $this->resource;

        return [
            'id' => $generation->id,
            'status' => $generation->status->value,
            'display_status' => match ($generation->status) {
                GenerationStatus::PendingSubmission, GenerationStatus::Queued => 'queued',
                GenerationStatus::Processing => 'processing',
                GenerationStatus::Succeeded => 'succeeded',
                GenerationStatus::Failed, GenerationStatus::Rejected => 'failed',
            },
            'status_detail' => $this->statusDetail($generation),
            'in_flight' => ! $generation->status->isTerminal(),
            'prompt' => $generation->prompt,
            'size' => $generation->size->value,
            'quality' => $generation->quality->value,
            'reference_images' => $generation->reference_images,
            'estimated_charge' => MoneyFormat::amount($generation->estimatedCharge),
            'max_charge' => MoneyFormat::amount($generation->maxCharge),
            'charge' => MoneyFormat::amount($generation->charge),
            'estimate_delta' => $this->estimateDelta($generation),
            'image_url' => $generation->imageIsAvailable() ? $generation->image_url : null,
            'image_expired' => $generation->image_url !== null && ! $generation->imageIsAvailable(),
            'image_expires_at' => $generation->image_url_expires_at?->toIso8601String(),
            'timeline' => array_values(array_filter([
                ['label' => 'Submitted', 'at' => $generation->created_at->toIso8601String()],
                $generation->submitted_at ? ['label' => 'Queued', 'at' => $generation->submitted_at->toIso8601String()] : null,
                $generation->started_at ? ['label' => 'Started', 'at' => $generation->started_at->toIso8601String()] : null,
                $generation->completed_at ? ['label' => $this->completionLabel($generation), 'at' => $generation->completed_at->toIso8601String()] : null,
            ])),
            'created_at' => $generation->created_at->toIso8601String(),
            'completed_at' => $generation->completed_at?->toIso8601String(),
        ];
    }

    private function statusDetail(Generation $generation): string
    {
        return match ($generation->status) {
            GenerationStatus::PendingSubmission => $generation->next_attempt_at !== null
                ? 'We’re busy right now. We’ll keep trying, and your credit stays reserved.'
                : 'Starting…',
            GenerationStatus::Queued => 'Waiting for a free slot.',
            GenerationStatus::Processing => 'Creating your image.',
            GenerationStatus::Succeeded => 'Done. You paid the final price; the rest of the reserved credit was returned.',
            GenerationStatus::Failed => 'We couldn’t create this image. You were not charged.',
            GenerationStatus::Rejected => match ($generation->error_code) {
                GenerationSubmitter::ERROR_ABANDONED => 'We couldn’t start this image, so it was cancelled. You were not charged.',
                default => (PixelforgeErrorCode::tryFrom((string) $generation->error_code)?->userMessage() ?? 'We couldn’t start this image.').' You were not charged.',
            },
        };
    }

    private function completionLabel(Generation $generation): string
    {
        return match ($generation->status) {
            GenerationStatus::Succeeded => 'Completed',
            GenerationStatus::Failed => 'Failed',
            default => 'Cancelled',
        };
    }

    private function estimateDelta(Generation $generation): ?string
    {
        if ($generation->charge_picos === null || $generation->estimated_charge_picos === 0) {
            return null;
        }

        $percent = (int) round(($generation->charge_picos - $generation->estimated_charge_picos) * 100 / $generation->estimated_charge_picos);

        return match (true) {
            $percent === 0 => 'Matched the estimate',
            $percent < 0 => abs($percent).'% below estimate',
            default => $percent.'% above estimate',
        };
    }
}
