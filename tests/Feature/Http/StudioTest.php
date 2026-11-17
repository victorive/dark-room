<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Domain\Generations\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

final class StudioTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPixelforge();
    }

    public function test_guests_cannot_use_the_studio_or_the_api_endpoints(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->post(route('quotes.store'))->assertRedirect(route('login'));
        $this->post(route('generations.store'))->assertRedirect(route('login'));
    }

    public function test_studio_lists_only_the_users_own_generations_with_display_money(): void
    {
        $user = $this->fundedUser(500);
        Generation::factory()->for($user)->submitted(GenerationStatus::Succeeded)->create([
            'charge_picos' => 78_475_000_000,
            'provider_cost_picos' => 62_780_000_000,
        ]);
        Generation::factory()->submitted()->create(); // someone else's

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Studio')
                ->has('generations.data', 1)
                ->where('generations.data.0.charge.display', '$0.078475')
                ->where('generations.data.0.charge.exact', '$0.078475000000')
                ->where('hasInFlight', false)
                ->where('balance', '$5.00')
                ->missing('auth.user.balance_picos'));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function filters(): iterable
    {
        yield 'all' => ['all', ['queued', 'processing', 'succeeded', 'failed', 'failed']];
        yield 'in progress' => ['active', ['queued', 'processing']];
        yield 'succeeded' => ['succeeded', ['succeeded']];
        yield 'failed includes not accepted' => ['failed', ['failed', 'failed']];
        yield 'unknown filter falls back to all' => ['bogus', ['queued', 'processing', 'succeeded', 'failed', 'failed']];
    }

    /**
     * @param  list<string>  $expected  display statuses, any order
     */
    #[DataProvider('filters')]
    public function test_gallery_filters_by_the_products_four_statuses(string $filter, array $expected): void
    {
        $user = $this->fundedUser();
        Generation::factory()->for($user)->submitted(GenerationStatus::Queued)->create();
        Generation::factory()->for($user)->submitted(GenerationStatus::Processing)->create();
        Generation::factory()->for($user)->succeeded()->create();
        Generation::factory()->for($user)->submitted(GenerationStatus::Failed)->create();
        Generation::factory()->for($user)->submitted(GenerationStatus::Rejected)->create();

        $this->actingAs($user)->get(route('dashboard', ['status' => $filter]))
            ->assertInertia(function (AssertableInertia $page) use ($expected) {
                $statuses = array_column($page->toArray()['props']['generations']['data'], 'display_status');
                sort($statuses);
                sort($expected);
                $this->assertSame($expected, $statuses);
            });
    }

    public function test_succeeded_generation_shows_the_final_price_and_a_timeline(): void
    {
        $this->fakePixelforge();
        $user = $this->fundedUser();
        $generation = $this->submit($user);
        $this->deliver($this->event('generation.succeeded', $this->snapshotOf($generation, 'succeeded')))->assertOk();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('generations.data.0.display_status', 'succeeded')
                ->where('generations.data.0.charge.exact', '$0.078475000000')
                ->has('generations.data.0.timeline', 4)
                ->where('generations.data.0.estimate_delta', fn (string $delta) => str_ends_with($delta, 'estimate'))
                ->missing('generations.data.0.cost_breakdown'));
    }

    public function test_in_flight_generations_turn_polling_on(): void
    {
        $user = $this->fundedUser();
        Generation::factory()->for($user)->submitted(GenerationStatus::Processing)->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('hasInFlight', true));
    }

    public function test_quote_returns_expected_and_maximum_charge(): void
    {
        $this->fakePixelforge();

        $this->actingAs($this->fundedUser(500))
            ->postJson(route('quotes.store'), [
                'prompt' => str_repeat('a', 400),
                'size' => '1536x1024',
                'quality' => 'high',
                'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png'],
            ])
            ->assertOk()
            // Documented worked maximum $0.373875 x 1.25.
            ->assertJsonPath('max_charge.exact', '$0.467343750000')
            ->assertJsonPath('affordable', true)
            ->assertJsonPath('balance', '$5.00');
    }

    public function test_quote_flags_an_unaffordable_generation(): void
    {
        $this->fakePixelforge();

        $this->actingAs($this->fundedUser(0))
            ->postJson(route('quotes.store'), ['prompt' => '', 'size' => '1024x1024', 'quality' => 'low', 'request_id' => (string) Str::uuid()])
            ->assertOk()
            ->assertJsonPath('affordable', false);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidSpecs(): iterable
    {
        $valid = ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'medium', 'request_id' => (string) Str::uuid()];

        yield 'unknown size' => [[...$valid, 'size' => '512x512'], 'size'];
        yield 'unknown quality' => [[...$valid, 'quality' => 'ultra'], 'quality'];
        yield 'prompt too long' => [[...$valid, 'prompt' => str_repeat('é', 4001)], 'prompt'];
        yield 'five references' => [[...$valid, 'reference_images' => array_fill(0, 5, 'https://e.com/a.png')], 'reference_images'];
        yield 'non-http reference' => [[...$valid, 'reference_images' => ['ftp://e.com/a.png']], 'reference_images.0'];
        yield 'not a url' => [[...$valid, 'reference_images' => ['not a url']], 'reference_images.0'];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidSpecs')]
    public function test_invalid_specs_are_rejected_before_reaching_pixelforge(array $payload, string $field): void
    {
        $this->fakePixelforge();

        $this->actingAs($this->fundedUser())->postJson(route('quotes.store'), $payload)->assertJsonValidationErrors($field);

        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/generations'));
    }

    public function test_prompt_limit_counts_characters_not_bytes(): void
    {
        $this->fakePixelforge();
        $user = $this->fundedUser();
        $quote = fn (string $character) => $this->actingAs($user)
            ->postJson(route('quotes.store'), ['prompt' => str_repeat($character, 4000), 'size' => '1024x1024', 'quality' => 'low'])
            ->assertOk()
            ->json('max_charge.exact');

        $this->assertSame($quote('e'), $quote('é'));
    }

    public function test_submitting_redirects_back_with_a_success_toast(): void
    {
        $this->fakePixelforge();
        $user = $this->fundedUser();

        $this->actingAs($user)
            ->post(route('generations.store'), ['prompt' => 'A lighthouse', 'size' => '1024x1024', 'quality' => 'low', 'request_id' => (string) Str::uuid()])
            ->assertRedirect(route('dashboard'))
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertSame(GenerationStatus::Queued, $user->generations()->sole()->status);
    }

    public function test_unaffordable_submit_explains_and_creates_nothing(): void
    {
        $this->fakePixelforge();

        $this->actingAs($this->fundedUser(0))
            ->from(route('dashboard'))
            ->post(route('generations.store'), ['prompt' => 'A lighthouse', 'size' => '1024x1024', 'quality' => 'high', 'request_id' => (string) Str::uuid()])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('balance');

        $this->assertSame(0, Generation::query()->count());
    }

    public function test_content_policy_rejection_is_recorded_on_the_generation_and_free(): void
    {
        $this->fakePixelforge(fn () => Http::response(PixelforgeFixtures::error('content_policy_violation'), 400));
        $user = $this->fundedUser(500);

        $this->actingAs($user)
            ->post(route('generations.store'), ['prompt' => '[blocked] something', 'size' => '1024x1024', 'quality' => 'low', 'request_id' => (string) Str::uuid()])
            ->assertRedirect(route('dashboard'));

        $generation = $user->generations()->sole();
        $this->assertSame(GenerationStatus::Rejected, $generation->status);
        $this->assertSame('content_policy_violation', $generation->error_code);
        $this->assertSame('$5.00', $user->refresh()->balance->format(2));
    }

    public function test_pixelforge_is_called_only_after_the_response_is_produced(): void
    {
        $handled = false;
        Event::listen(RequestHandled::class, function () use (&$handled): void {
            $handled = true;
        });

        $calledAfterResponse = null;
        $this->fakePixelforge(function (Request $request) use (&$handled, &$calledAfterResponse) {
            $calledAfterResponse = $handled;

            return Http::response($this->providerQueued($request), 202);
        });

        $user = $this->fundedUser();

        $this->actingAs($user)
            ->post(route('generations.store'), ['prompt' => 'A lighthouse', 'size' => '1024x1024', 'quality' => 'low', 'request_id' => (string) Str::uuid()])
            ->assertRedirect(route('dashboard'));

        $this->assertTrue($calledAfterResponse, 'Pixelforge was called before the response was ready.');
        $this->assertSame(GenerationStatus::Queued, $user->generations()->sole()->status);
    }

    public function test_a_repeated_request_id_creates_one_generation_and_one_hold(): void
    {
        $this->fakePixelforge();
        $user = $this->fundedUser(500);
        $payload = ['prompt' => 'A lighthouse', 'size' => '1024x1024', 'quality' => 'low', 'request_id' => (string) Str::uuid()];

        $this->actingAs($user)->post(route('generations.store'), $payload)->assertRedirect(route('dashboard'));
        $this->actingAs($user)->post(route('generations.store'), $payload)->assertRedirect(route('dashboard'));

        $generation = $user->generations()->sole();
        $this->assertSame(['hold' => 1], $this->ledgerTypes($generation));
        $this->assertSame(1, Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/generations'))->count());
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_a_request_id_is_required_and_must_be_a_uuid(): void
    {
        $this->fakePixelforge();
        $payload = ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'low'];

        $this->actingAs($this->fundedUser())->post(route('generations.store'), $payload)->assertSessionHasErrors('request_id');
        $this->actingAs($this->fundedUser())->post(route('generations.store'), [...$payload, 'request_id' => 'nope'])->assertSessionHasErrors('request_id');
    }

    public function test_the_same_request_id_from_another_user_is_a_separate_generation(): void
    {
        $this->fakePixelforge();
        $requestId = (string) Str::uuid();
        $payload = ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'low', 'request_id' => $requestId];

        $this->actingAs($this->fundedUser())->post(route('generations.store'), $payload);
        $this->actingAs($this->fundedUser())->post(route('generations.store'), $payload);

        $this->assertSame(2, Generation::query()->where('client_request_id', $requestId)->count());
    }

    public function test_pricing_outage_creates_nothing(): void
    {
        Http::fake([self::PF_BASE.'/pricing' => Http::response('down', 503)]);

        $this->actingAs($this->fundedUser())
            ->from(route('dashboard'))
            ->post(route('generations.store'), ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'low', 'request_id' => (string) Str::uuid()])
            ->assertSessionHasErrors('prompt');

        $this->assertSame(0, Generation::query()->count());
    }

    public function test_users_cannot_see_admin_report(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.report'))->assertForbidden();
    }
}
