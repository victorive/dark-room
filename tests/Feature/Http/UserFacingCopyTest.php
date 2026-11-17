<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Domain\Generations\GenerationStatus;
use App\Http\Resources\GenerationResource;
use App\Integrations\Pixelforge\PixelforgeErrorCode;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

final class UserFacingCopyTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const array INTERNALS = ['pixelforge', 'provider', 'token', 'webhook', 'markup', 'service fee', '25%'];

    public function test_error_messages_shown_to_users_never_name_the_provider(): void
    {
        foreach (PixelforgeErrorCode::cases() as $code) {
            $this->assertFreeOfInternals($code->userMessage());
        }
    }

    public function test_generation_payloads_for_every_status_never_leak_provider_details(): void
    {
        $user = User::factory()->create();

        foreach (GenerationStatus::cases() as $status) {
            $factory = Generation::factory()->for($user);
            $factory = $status === GenerationStatus::Succeeded ? $factory->succeeded() : $factory->submitted($status);

            $generation = $factory->create([
                'error_code' => $status === GenerationStatus::Rejected ? 'content_policy_violation' : null,
                'error_message' => $status === GenerationStatus::Rejected ? 'Pixelforge rejected this prompt under its content policy.' : null,
            ]);

            $this->assertFreeOfInternals(json_encode((new GenerationResource($generation))->toArray(Request::create('/')), JSON_THROW_ON_ERROR));
        }
    }

    private function assertFreeOfInternals(string $text): void
    {
        foreach (self::INTERNALS as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $text);
        }
    }
}
