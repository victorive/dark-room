<?php

namespace App\Providers;

use App\Domain\Pricing\CurrentPricing;
use App\Domain\Pricing\Markup;
use App\Integrations\Pixelforge\HttpPixelforgeClient;
use App\Integrations\Pixelforge\PixelforgeClient;
use App\Integrations\Pixelforge\WebhookSignature;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\Events\CacheFailedOver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PixelforgeClient::class, fn ($app): HttpPixelforgeClient => new HttpPixelforgeClient(
            http: $app->make(Factory::class),
            baseUrl: (string) config('pixelforge.base_url'),
            apiKey: is_string($key = config('pixelforge.api_key')) ? $key : null,
            connectTimeoutSeconds: (int) config('pixelforge.http.connect_timeout'),
            timeoutSeconds: (int) config('pixelforge.http.timeout'),
        ));

        $this->app->singleton(CurrentPricing::class, fn ($app): CurrentPricing => new CurrentPricing(
            client: $app->make(PixelforgeClient::class),
            cache: $app->make('cache.store'),
            ttlSeconds: (int) config('pixelforge.pricing_cache_seconds'),
        ));

        $this->app->bind(WebhookSignature::class, fn (): WebhookSignature => new WebhookSignature(
            secret: is_string($secret = config('pixelforge.webhook_secret')) ? $secret : null,
            toleranceSeconds: (int) config('pixelforge.webhook_tolerance'),
        ));

        $this->app->singleton(Markup::class, fn (): Markup => Markup::of((string) config('pixelforge.markup')));
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();

        Event::listen(CacheFailedOver::class, fn (CacheFailedOver $event) => Log::warning(
            'Cache store unavailable; using the next store.',
            ['store' => $event->storeName, 'error' => $event->exception->getMessage()],
        ));

        Gate::define('accessAdmin', fn (User $user): bool => $user->isAdmin());
    }

    /**
     * A single user cannot drain the provider quota: per-minute keeps normal bursts safe,
     * per-day caps the total even when spread out.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('generations', function (Request $request): array {
            $key = (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());

            return [
                Limit::perMinute(10)->by('minute:'.$key),
                Limit::perDay(100)->by('day:'.$key),
            ];
        });
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        if (app()->isProduction()) {
            URL::forceHttps();
        }
        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
