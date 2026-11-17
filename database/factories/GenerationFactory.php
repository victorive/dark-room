<?php

namespace Database\Factories;

use App\Domain\Generations\GenerationStatus;
use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    protected $model = Generation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'idempotency_key' => (string) Str::uuid(),
            'status' => GenerationStatus::PendingSubmission,
            'prompt' => fake()->sentence(),
            'size' => ImageSize::Square,
            'quality' => ImageQuality::Medium,
            'reference_images' => [],
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'markup' => '1.25',
            'estimated_cost_picos' => 56_000_000_000,
            'estimated_charge_picos' => 70_000_000_000,
            'max_charge_picos' => 87_000_000_000,
        ];
    }

    public function submitted(GenerationStatus $status = GenerationStatus::Queued): static
    {
        return $this->state(fn () => [
            'status' => $status,
            'provider_id' => 'gen_'.Str::ulid(),
            'submitted_at' => now(),
            'completed_at' => $status->isTerminal() ? now() : null,
        ]);
    }

    public function succeeded(int $providerCostPicos = 62_780_000_000): static
    {
        return $this->submitted(GenerationStatus::Succeeded)->state(fn () => [
            'provider_cost_picos' => $providerCostPicos,
            'charge_picos' => intdiv($providerCostPicos * 5, 4),
        ]);
    }
}
