<?php

namespace App\Providers;

use App\Services\SeoService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        $this->configureRateLimiters();

        View::composer('app', function (\Illuminate\View\View $view): void {
            $view->with('seo', app(SeoService::class)->forRequest(request()));
        });
    }

    protected function configureRateLimiters(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('smart-qr-activate', function (Request $request): Limit {
            $code = strtoupper(trim((string) $request->route('code', '')));

            return Limit::perMinute(6)->by($code.'|'.$request->ip());
        });

        RateLimiter::for('account-claim', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('public-review-write', function (Request $request): Limit {
            $slug = strtolower(trim((string) $request->route('slug', '')));

            return Limit::perMinute(15)->by($slug.'|'.$request->ip());
        });

        RateLimiter::for('google-maps-resolve', function (Request $request): Limit {
            $key = $request->user() ? 'u:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(20)->by($key);
        });
    }
}
