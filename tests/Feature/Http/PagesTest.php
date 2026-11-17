<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class PagesTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_landing_page_renders_for_guests(): void
    {
        $this->get(route('home'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Landing'));
    }

    public function test_forgot_password_is_offered_only_when_a_real_mailer_is_configured(): void
    {
        config(['mail.default' => 'log']);
        $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->where('canResetPassword', false));

        config(['mail.default' => 'smtp']);
        $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->where('canResetPassword', true));
    }

    public function test_settings_page_renders(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Settings'));
    }

    public function test_admin_flag_is_shared_for_navigation(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('auth.isAdmin', true));
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('auth.isAdmin', false));
    }
}
