<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Billing\Ledger;
use App\Domain\Billing\Money;
use App\Domain\Generations\Data\GenerationSpec;
use App\Domain\Generations\GenerationSubmitter;
use App\Domain\Generations\ImageQuality;
use App\Domain\Generations\ImageSize;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

trait InteractsWithPixelforge
{
    protected const string PF_BASE = 'https://pixelforge.test/v1';

    protected const string PF_SECRET = 'whsec_test_secret';

    protected function setUpPixelforge(): void
    {
        config([
            'pixelforge.base_url' => self::PF_BASE,
            'pixelforge.api_key' => 'pf_test_key',
            'pixelforge.webhook_secret' => self::PF_SECRET,
        ]);

        Http::preventStrayRequests();
    }

    /**
     * @param  (callable(Request): mixed)|null  $create  override the create response
     */
    protected function fakePixelforge(?callable $create = null): void
    {
        Http::fake([
            self::PF_BASE.'/pricing' => Http::response(PixelforgeFixtures::pricing()),
            self::PF_BASE.'/generations' => $create ?? fn (Request $request) => Http::response($this->providerQueued($request), 202),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function providerQueued(Request $request): array
    {
        $body = $this->wireBody($request);

        return PixelforgeFixtures::generation('queued', [
            'id' => $this->providerIdFor($request->header('Idempotency-Key')[0] ?? ''),
            'prompt' => $body['prompt'],
            'size' => $body['size'],
            'quality' => $body['quality'],
            'metadata' => $body['metadata'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function wireBody(Request $request): array
    {
        return json_decode($request->body(), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function providerIdFor(string $idempotencyKey): string
    {
        return 'gen_'.substr(hash('sha256', $idempotencyKey), 0, 26);
    }

    protected function fundedUser(int $cents = 500): User
    {
        $user = User::factory()->create();

        if ($cents > 0) {
            app(Ledger::class)->topUp($user, Money::ofCents($cents), (string) Str::uuid());
        }

        return $user->refresh();
    }

    protected function spec(string $prompt = 'A lighthouse at dawn', ImageQuality $quality = ImageQuality::Medium): GenerationSpec
    {
        return new GenerationSpec($prompt, ImageSize::Square, $quality);
    }

    protected function submit(User $user, ?GenerationSpec $spec = null): Generation
    {
        return app(GenerationSubmitter::class)->submit($user, $spec ?? $this->spec());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function snapshotOf(Generation $generation, string $status, array $overrides = []): array
    {
        $base = [
            'id' => $generation->provider_id ?? $this->providerIdFor($generation->idempotency_key),
            'prompt' => $generation->prompt,
            'size' => $generation->size->value,
            'quality' => $generation->quality->value,
            'metadata' => ['generation_id' => $generation->id, 'user_id' => (string) $generation->user_id],
        ];

        if ($status === 'succeeded') {
            $base['usage'] = ['input_text_tokens' => 6, 'input_image_tokens' => 0, 'output_tokens' => 1100, 'reasoning_tokens' => 1500, 'total_tokens' => 2606];
        }

        return PixelforgeFixtures::generation($status, array_replace($base, $overrides));
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    protected function event(string $type, array $object, ?string $eventId = null): array
    {
        return [
            'id' => $eventId ?? 'evt_'.Str::ulid(),
            'object' => 'event',
            'type' => $type,
            'created_at' => now()->toIso8601ZuluString(),
            'data' => ['object' => $object],
        ];
    }

    protected function signature(string $body, ?int $timestamp = null, string $secret = self::PF_SECRET): string
    {
        $timestamp ??= now()->getTimestamp();

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return TestResponse<JsonResponse>
     */
    protected function deliver(array $event, ?string $signature = null): TestResponse
    {
        $body = json_encode($event, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => $signature ?? $this->signature($body),
            'HTTP_PIXELFORGE_EVENT_ID' => $event['id'],
        ], $body);
    }

    protected function assertLedgerMatchesBalance(User $user): void
    {
        $sum = (int) LedgerEntry::query()->where('user_id', $user->id)->sum('amount_picos');

        $this->assertSame($sum, $user->refresh()->balance_picos, 'Cached balance drifted from SUM(ledger).');
        $this->assertGreaterThanOrEqual(0, $user->balance_picos);
    }

    /**
     * @return array<string, int> ledger entry type => count for the generation
     */
    protected function ledgerTypes(Generation $generation): array
    {
        return LedgerEntry::query()
            ->where('generation_id', $generation->id)
            ->get()
            ->countBy(fn (LedgerEntry $entry): string => $entry->type->value)
            ->sortKeys()
            ->all();
    }
}
