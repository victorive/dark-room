<?php

declare(strict_types=1);

namespace Tests\Feature\Generations;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\InteractsWithPixelforge;
use Tests\TestCase;

final class GenerationRateLimitTest extends TestCase
{
    use InteractsWithPixelforge, LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPixelforge();
        $this->fakePixelforge();
    }

    public function test_a_user_is_limited_to_ten_submissions_a_minute(): void
    {
        $user = $this->fundedUser(10000);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            RateLimiter::hit(md5('generations'.'minute:'.$user->id), 60);
        }

        $this->actingAs($user)->post(route('generations.store'))->assertTooManyRequests();
    }

    public function test_a_user_is_limited_to_one_hundred_submissions_a_day(): void
    {
        $user = $this->fundedUser(10000);

        for ($attempt = 0; $attempt < 100; $attempt++) {
            RateLimiter::hit(md5('generations'.'day:'.$user->id), 86400);
        }

        $this->actingAs($user)->post(route('generations.store'))->assertTooManyRequests();
    }

    public function test_another_user_is_not_affected_by_someone_elses_limit(): void
    {
        $limited = $this->fundedUser(10000);
        $other = $this->fundedUser(10000);

        for ($attempt = 0; $attempt < 100; $attempt++) {
            RateLimiter::hit(md5('generations'.'day:'.$limited->id), 86400);
        }

        $this->actingAs($other)
            ->post(route('generations.store'), ['prompt' => 'A lighthouse'])
            ->assertSessionHasErrors('size');
    }
}
