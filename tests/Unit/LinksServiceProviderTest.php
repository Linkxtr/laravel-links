<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Linkxtr\Links\Contracts\DeviceDetectorContract;
use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\Http\Controllers\RedirectController;
use Linkxtr\Links\LinksServiceProvider;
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

covers([LinksServiceProvider::class]);

test('service provider registers singletons, views, publishable assets, and default routes', function (): void {
    Carbon::setTestNow('2026-12-14 10:20:30');

    config()->set('laravel-links', []);
    Route::setRoutes(new RouteCollection);
    $provider = new LinksServiceProvider(app());
    $provider->register();
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(config('laravel-links.prefix'))->toBe('l')
        ->and(app()->isShared(LinkCacheContract::class))->toBeTrue()
        ->and(app()->isShared(CloudflareGeoDetector::class))->toBeTrue()
        ->and(app()->isShared(NullGeoDetector::class))->toBeTrue()
        ->and(app()->isShared(MaxMindGeoDetector::class))->toBeTrue()
        ->and(app()->isShared(GeoDetectorManager::class))->toBeTrue()
        ->and(app()->isShared(PixelScriptRenderer::class))->toBeTrue()
        ->and(app()->isShared(LinkAnalytics::class))->toBeTrue()
        ->and(app()->isShared(LinkRedirectionEngine::class))->toBeTrue()
        ->and(app()->isShared(LinkManager::class))->toBeTrue()
        ->and(app(LinkCacheContract::class))->toBeInstanceOf(LaravelLinkCache::class)
        ->and(app(DeviceDetectorContract::class))->toBeInstanceOf(LightweightAgentDetector::class)
        ->and(app(GeoDetectorContract::class))->toBeInstanceOf(GeoDetectorContract::class)
        ->and(app('laravel-links'))->toBeInstanceOf(LinkManager::class)
        ->and(view()->exists('laravel-links::pixel-bridge'))->toBeTrue()
        ->and(view()->exists('laravel-links::password-challenge'))->toBeTrue();

    $redirectRoute = Route::getRoutes()->getByName('laravel-links.redirect');
    $verifyRoute = Route::getRoutes()->getByName('laravel-links.password.verify');

    expect($redirectRoute)->not->toBeNull()
        ->and($redirectRoute?->uri())->toBe('l/{slug}')
        ->and($redirectRoute?->getAction('controller'))->toBe('\\'.RedirectController::class.'@redirect')
        ->and($redirectRoute?->methods())->toContain('GET')
        ->and($redirectRoute?->gatherMiddleware())->toBe(['web'])
        ->and($verifyRoute)->not->toBeNull()
        ->and($verifyRoute?->uri())->toBe('l/{slug}/verify')
        ->and($verifyRoute?->getAction('controller'))->toBe('\\'.RedirectController::class.'@verifyPassword')
        ->and($verifyRoute?->methods())->toContain('POST');

    $configPublish = ServiceProvider::pathsToPublish(LinksServiceProvider::class, 'laravel-links-config');
    $viewsPublish = ServiceProvider::pathsToPublish(LinksServiceProvider::class, 'laravel-links-views');
    $migrationsPublish = ServiceProvider::pathsToPublish(LinksServiceProvider::class, 'laravel-links-migrations');
    $allPublish = ServiceProvider::pathsToPublish(LinksServiceProvider::class, 'laravel-links');

    $expectedMigrationTarget = database_path('migrations/2026_12_14_102030_create_laravel_links_tables.php');

    expect(realpath((string) array_key_first($configPublish)))->toBe(realpath(__DIR__.'/../../config/laravel-links.php'))
        ->and(realpath((string) array_key_first($viewsPublish)))->toBe(realpath(__DIR__.'/../../resources/views'))
        ->and(realpath((string) array_key_first($migrationsPublish)))->toBe(realpath(__DIR__.'/../../database/migrations/create_laravel_links_tables.php.stub'))
        ->and(array_values($configPublish))->toBe([config_path('laravel-links.php')])
        ->and(array_values($viewsPublish))->toBe([resource_path('views/vendor/laravel-links')])
        ->and(array_values($migrationsPublish))->toBe([$expectedMigrationTarget])
        ->and(array_values($allPublish))->toBe([
            config_path('laravel-links.php'),
            resource_path('views/vendor/laravel-links'),
            $expectedMigrationTarget,
        ]);

    Carbon::setTestNow();
});

test('service provider supports custom domain, trimmed prefix, empty prefix, maxmind path, and disabling routes', function (): void {
    config()->set('laravel-links.geo.maxmind_database_path', 123);
    config()->set('laravel-links.geo.driver', 'maxmind');
    config()->set('laravel-links.domain', 'go.example.com');
    config()->set('laravel-links.prefix', '/short/');
    config()->set('laravel-links.routes_enabled', true);

    Route::setRoutes(new RouteCollection);
    $provider = new LinksServiceProvider(app());
    $provider->register();
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(app(GeoDetectorContract::class))->toBeInstanceOf(MaxMindGeoDetector::class)
        ->and(Route::getRoutes()->getByName('laravel-links.redirect')?->uri())->toBe('short/{slug}')
        ->and(Route::getRoutes()->getByName('laravel-links.password.verify')?->uri())->toBe('short/{slug}/verify')
        ->and(Route::getRoutes()->getByName('laravel-links.redirect')?->getDomain())->toBe('go.example.com');

    config()->set('laravel-links.domain', '');
    config()->set('laravel-links.prefix', '');
    Route::setRoutes(new RouteCollection);
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(Route::getRoutes()->getByName('laravel-links.redirect')?->uri())->toBe('{slug}')
        ->and(Route::getRoutes()->getByName('laravel-links.redirect')?->getDomain())->toBeNull()
        ->and(Route::getRoutes()->getByName('laravel-links.password.verify')?->uri())->toBe('{slug}/verify');

    config()->set('laravel-links.routes_enabled', false);
    Route::setRoutes(new RouteCollection);
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(Route::getRoutes()->getByName('laravel-links.redirect'))->toBeNull()
        ->and(Route::getRoutes()->getByName('laravel-links.password.verify'))->toBeNull();

    $withoutRoutesFlag = config('laravel-links');
    unset($withoutRoutesFlag['routes_enabled'], $withoutRoutesFlag['middleware']);
    config()->set('laravel-links', $withoutRoutesFlag);
    Route::setRoutes(new RouteCollection);
    $provider->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(Route::getRoutes()->getByName('laravel-links.redirect')?->gatherMiddleware())->toBe(['web']);
});
