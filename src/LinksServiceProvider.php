<?php

declare(strict_types=1);

namespace Linkxtr\Links;

use Carbon\Carbon;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Linkxtr\Links\Contracts\DeviceDetectorContract;
use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\Http\Controllers\RedirectController;
use Linkxtr\Links\Services\CloudflareGeoDetector;
use Linkxtr\Links\Services\GeoDetectorManager;
use Linkxtr\Links\Services\LaravelLinkCache;
use Linkxtr\Links\Services\LightweightAgentDetector;
use Linkxtr\Links\Services\LinkAnalytics;
use Linkxtr\Links\Services\LinkManager;
use Linkxtr\Links\Services\LinkRedirectionEngine;
use Linkxtr\Links\Services\MaxMindGeoDetector;
use Linkxtr\Links\Services\NullGeoDetector;
use Linkxtr\Links\Services\PixelScriptRenderer;

final class LinksServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/laravel-links.php', 'laravel-links');

        $this->app->singleton(LinkCacheContract::class, LaravelLinkCache::class);
        $this->app->singleton(CloudflareGeoDetector::class);
        $this->app->singleton(NullGeoDetector::class);
        $this->app->singleton(MaxMindGeoDetector::class, function (): MaxMindGeoDetector {
            $path = config('laravel-links.geo.maxmind_database_path');

            return new MaxMindGeoDetector(is_string($path) ? $path : null);
        });

        $this->app->singleton(GeoDetectorManager::class);
        $this->app->bind(GeoDetectorContract::class, static fn (Application $app): GeoDetectorContract => $app->make(GeoDetectorManager::class)->driver());
        $this->app->bind(DeviceDetectorContract::class, LightweightAgentDetector::class);

        $this->app->singleton(PixelScriptRenderer::class);
        $this->app->singleton(LinkAnalytics::class);
        $this->app->singleton(LinkRedirectionEngine::class);
        $this->app->singleton(LinkManager::class);
        $this->app->alias(LinkManager::class, 'laravel-links');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'laravel-links');

        if ($this->app->runningInConsole()) {
            $configSource = __DIR__.'/../config/laravel-links.php';
            $viewsSource = __DIR__.'/../resources/views';
            $migrationSource = __DIR__.'/../database/migrations/create_laravel_links_tables.php.stub';
            $migrationTarget = database_path('migrations/'.Carbon::now()->format('Y_m_d_His').'_create_laravel_links_tables.php');

            $this->publishes([
                $configSource => config_path('laravel-links.php'),
            ], 'laravel-links-config');

            $this->publishes([
                $viewsSource => resource_path('views/vendor/laravel-links'),
            ], 'laravel-links-views');

            $this->publishes([
                $migrationSource => $migrationTarget,
            ], 'laravel-links-migrations');

            $this->publishes([
                $configSource => config_path('laravel-links.php'),
                $viewsSource => resource_path('views/vendor/laravel-links'),
                $migrationSource => $migrationTarget,
            ], 'laravel-links');
        }

        if (Config::boolean('laravel-links.routes_enabled', true)) {
            $this->registerRoutes();
        }
    }

    private function registerRoutes(): void
    {
        /** @var string $prefix */
        $prefix = config('laravel-links.prefix', 'l');
        /** @var string|null $domain */
        $domain = config('laravel-links.domain');
        /** @var list<string> $middleware */
        $middleware = config('laravel-links.middleware', ['web']);

        $router = Route::middleware($middleware);

        if (is_string($domain) && $domain !== '') {
            $router = $router->domain($domain);
        }

        $trimmedPrefix = trim($prefix, '/');
        $redirectUri = $trimmedPrefix.'/{slug}';
        $verifyUri = $trimmedPrefix.'/{slug}/verify';

        $router->get($redirectUri, [RedirectController::class, 'redirect'])
            ->where('slug', '[a-zA-Z0-9_\-]+')
            ->name('laravel-links.redirect');

        $router->post($verifyUri, [RedirectController::class, 'verifyPassword'])
            ->where('slug', '[a-zA-Z0-9_\-]+')
            ->name('laravel-links.password.verify');
    }
}
