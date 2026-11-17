<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\RateLimiting\Unlimited;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    private function configureActions(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn () => Inertia::render('auth/Login'));

        Fortify::registerView(fn () => Inertia::render('auth/Register', [
            'strongPasswords' => app()->isProduction(),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(20)->by($throttleKey);
        });

        // Registration and the other Fortify POSTs had no limit at all.
        // Screens stay unlimited: the limiter only counts state-changing requests.
        RateLimiter::for('auth-posts', fn (Request $request): Limit|Unlimited => $request->isMethod('POST')
            ? Limit::perMinute(30)->by($request->ip())
            : Limit::none());
    }
}
