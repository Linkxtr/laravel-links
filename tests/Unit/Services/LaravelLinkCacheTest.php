<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Linkxtr\Links\DTOs\CachedLink;
use Linkxtr\Links\Services\LaravelLinkCache;

covers([LaravelLinkCache::class]);

test('cache stores, expires via ttl, retrieves, and forgets cached links', function (): void {
    Carbon::setTestNow('2026-12-14 12:00:00');

    Config::set('laravel-links.cache', [
        'prefix' => 'test-prefix:',
        'store' => '',
    ]);

    $cache = new LaravelLinkCache;
    $dto = new CachedLink(1, 'u1', 'slug-1', 'https://example.com', null, 'active', 302, null, null, 0, null);
    $other = new CachedLink(2, 'u2', 'slug-2', 'https://example.com/2', null, 'active', 302, null, null, 0, null);

    expect($cache->get('slug-1'))->toBeNull();

    $cache->put('slug-1', $dto);
    $cache->put('slug-2', $other);
    expect($cache->get('slug-1'))->toEqual($dto)
        ->and(Cache::store()->get('test-prefix:slug-1'))->toEqual($dto);

    $cache->forget('slug-1');
    expect($cache->get('slug-1'))->toBeNull()
        ->and($cache->get('slug-2'))->toEqual($other);

    Carbon::setTestNow('2026-12-15 12:00:00');
    expect($cache->get('slug-2'))->toBeNull();

    Carbon::setTestNow('2026-12-14 12:00:00');
    $cache->put('slug-short', $other);
    Carbon::setTestNow('2026-12-15 11:59:59');
    expect($cache->get('slug-short'))->toEqual($other);

    Carbon::setTestNow();
});

test('cache returns null and skips writes when disabled', function (): void {
    Config::set('laravel-links.cache.enabled', 0);

    $cache = new LaravelLinkCache;
    $dto = new CachedLink(1, 'u1', 'slug-disabled', 'https://example.com', null, 'active', 302, null, null, 0, null);

    $cache->put('slug-disabled', $dto);
    expect($cache->get('slug-disabled'))->toBeNull()
        ->and(Cache::get('laravel-links:slug:slug-disabled'))->toBeNull();

    Config::set('laravel-links.cache.enabled', 1);
    $cache->put('slug-disabled', $dto);
    expect($cache->get('slug-disabled'))->toEqual($dto);

    Config::set('laravel-links.cache.enabled', false);
    expect($cache->get('slug-disabled'))->toBeNull();
});

test('cache uses configured named store and ignores non-CachedLink entries', function (): void {
    Config::set('laravel-links.cache.enabled', true);
    Config::set('laravel-links.cache.store', 'array');
    Config::set('laravel-links.cache.prefix', 'custom:');

    Cache::store('array')->put('custom:bad', 'not-a-dto', 60);

    $cache = new LaravelLinkCache;
    expect($cache->get('bad'))->toBeNull();
});
