<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class RouteArchitectureTest extends TestCase
{
    /**
     * @return list<LaravelRoute>
     */
    private function appRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (LaravelRoute $route): bool => str_starts_with((string) $route->getActionName(), 'App\\') || $route->getName() === 'home',
        ));
    }

    public function test_every_app_route_is_named(): void
    {
        $this->assertNotEmpty($this->appRoutes());

        foreach ($this->appRoutes() as $route) {
            $this->assertNotNull($route->getName(), "Route {$route->uri()} has no name.");
        }
    }

    public function test_admin_routes_require_login_and_the_admin_gate(): void
    {
        $admin = array_filter($this->appRoutes(), fn (LaravelRoute $route): bool => str_starts_with($route->uri(), 'admin/'));
        $this->assertNotEmpty($admin);

        foreach ($admin as $route) {
            $this->assertContains('auth', $route->gatherMiddleware(), "{$route->uri()} is not behind auth.");
            $this->assertContains('can:accessAdmin', $route->gatherMiddleware(), "{$route->uri()} is not behind the admin gate.");
        }
    }

    public function test_studio_and_billing_routes_are_members_only(): void
    {
        foreach (['dashboard', 'quotes.store', 'generations.store', 'billing.index', 'billing.top-ups.store'] as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Route {$name} is missing.");
            $this->assertContains('member', $route->gatherMiddleware(), "{$name} is not members-only.");
        }
    }

    public function test_only_public_pages_and_the_webhook_skip_authentication(): void
    {
        $public = ['home', 'webhooks.pixelforge'];

        foreach ($this->appRoutes() as $route) {
            if (! in_array($route->getName(), $public, true)) {
                $this->assertContains('auth', $route->gatherMiddleware(), "{$route->uri()} is not behind auth.");
            }
        }
    }

    public function test_the_webhook_is_outside_the_web_group_so_it_has_no_session_or_csrf(): void
    {
        $webhook = Route::getRoutes()->getByName('webhooks.pixelforge');

        $this->assertNotNull($webhook);
        $this->assertNotContains('web', $webhook->gatherMiddleware());
    }

    public function test_state_changing_routes_are_rate_limited(): void
    {
        $limited = ['generations.store', 'quotes.store', 'billing.top-ups.store', 'admin.operations.verify-ledger', 'webhooks.pixelforge'];

        foreach ($limited as $name) {
            $middleware = Route::getRoutes()->getByName($name)?->gatherMiddleware() ?? [];
            $this->assertNotEmpty(array_filter($middleware, fn ($m): bool => is_string($m) && str_starts_with($m, 'throttle:')), "{$name} has no throttle.");
        }
    }

    public function test_the_local_disk_does_not_expose_public_storage_routes(): void
    {
        $this->assertNull(Route::getRoutes()->getByName('storage.local'));
    }
}
