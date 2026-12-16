<?php

namespace App\Providers;

use App\Listeners\TelegramNotifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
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
        // Один разрешённый источник библиотека CORS отдаёт всем без проверки,
        // поэтому источники сайта задаются точными шаблонами.
        config([
            'cors.allowed_origins' => [],
            'cors.allowed_origins_patterns' => array_map(
                fn (string $origin) => '#^'.preg_quote(rtrim($origin, '/'), '#').'$#',
                config('crm.site_origins'),
            ),
        ]);

        Event::subscribe(TelegramNotifier::class);

        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));
        RateLimiter::for('leads', fn (Request $request) => Limit::perHour(10)->by($request->ip()));
        RateLimiter::for('wa-clicks', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
    }
}
