<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

final class AuthRateLimitTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_register_posts_are_limited_per_ip(): void
    {
        $payload = [
            'name' => 'Mallory',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'short',
        ];

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->post(route('register.store'), $payload)->assertSessionHasErrors();
        }

        $this->post(route('register.store'), $payload)->assertTooManyRequests();
    }

    public function test_auth_screens_are_not_limited(): void
    {
        for ($attempt = 0; $attempt < 15; $attempt++) {
            $this->get(route('register'))->assertOk();
            $this->get(route('login'))->assertOk();
        }
    }
}
