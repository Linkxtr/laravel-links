<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Config;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\DTOs\CachedLink;
use Linkxtr\Links\Exceptions\LinkExpiredException;
use Linkxtr\Links\Exceptions\LinkLimitReachedException;
use Linkxtr\Links\Exceptions\LinkNotFoundException;
use Linkxtr\Links\Exceptions\LinkPasswordRequiredException;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Services\LinkRedirectionEngine;

covers([LinkRedirectionEngine::class]);

test('resolveBySlug fetches from cache first, then database, and throws on missing slug', function (): void {
    $engine = app(LinkRedirectionEngine::class);
    $cache = app(LinkCacheContract::class);

    $link = Link::factory()->create([
        'slug' => 'db-link',
        'tenant_id' => 't1',
        'destination_url' => 'https://example.com/db',
    ]);

    $resolved = $engine->resolveBySlug('db-link', 't1');
    expect($resolved->id)->toBe($link->id)
        ->and($cache->get('t1:db-link'))->not->toBeNull();

    $link->update(['destination_url' => 'https://example.com/updated']);
    $cache->put('t1:db-link', $resolved);
    expect($engine->resolveBySlug('db-link', 't1')->destinationUrl)->toBe('https://example.com/db');

    $unscoped = Link::factory()->create(['slug' => 'global-link', 'destination_url' => 'https://example.com/global']);
    expect($engine->resolveBySlug('global-link')->id)->toBe($unscoped->id)
        ->and($cache->get('global-link'))->not->toBeNull();

    $emptyTenantLink = Link::factory()->create(['slug' => 'global-empty-tenant', 'destination_url' => 'https://example.com/empty']);
    expect($engine->resolveBySlug('global-empty-tenant', '')->id)->toBe($emptyTenantLink->id)
        ->and($cache->get('global-empty-tenant'))->not->toBeNull()
        ->and($cache->get(':global-empty-tenant'))->toBeNull();

    expect(fn (): CachedLink => $engine->resolveBySlug('non-existent'))
        ->toThrow(LinkNotFoundException::class, 'Short link not found for slug: non-existent');
});

test('resolveDestinationUrl enforces active, expiry, click limit, and password protection', function (): void {
    $engine = app(LinkRedirectionEngine::class);
    $request = Request::create('/l/test', 'GET');

    $paused = new CachedLink(1, 'u1', 'p', 'https://example.com', null, 'paused', 302, null, null, 0, null);
    expect(fn (): string => $engine->resolveDestinationUrl($paused, $request))
        ->toThrow(LinkExpiredException::class);

    $expired = new CachedLink(2, 'u2', 'e', 'https://example.com', null, 'active', 302, Carbon::now()->subSeconds(10)->getTimestamp(), null, 0, null);
    expect(fn (): string => $engine->resolveDestinationUrl($expired, $request))
        ->toThrow(LinkExpiredException::class);

    $limited = new CachedLink(3, 'u3', 'l', 'https://example.com', null, 'active', 302, null, 5, 5, null);
    expect(fn (): string => $engine->resolveDestinationUrl($limited, $request))
        ->toThrow(LinkLimitReachedException::class);

    $protected = new CachedLink(4, 'u4', 'pw', 'https://example.com', null, 'active', 302, null, null, 0, bcrypt('secret'));
    expect(fn (): string => $engine->resolveDestinationUrl($protected, $request))
        ->toThrow(LinkPasswordRequiredException::class);

    $session = new Store('laravel', new ArraySessionHandler(120));
    $request->setLaravelSession($session);
    expect(fn (): string => $engine->resolveDestinationUrl($protected, $request))
        ->toThrow(LinkPasswordRequiredException::class);

    $session->put('laravel_links_auth_u4', true);
    expect($engine->passwordSessionKey('u4'))->toBe('laravel_links_auth_u4')
        ->and($engine->resolveDestinationUrl($protected, $request))->toBe('https://example.com');
});

test('resolveDestinationUrl merges utm parameters while preserving existing query params and fragments', function (): void {
    $engine = app(LinkRedirectionEngine::class);
    $request = Request::create('/l/utm', 'GET');

    $emptyUtm = new CachedLink(1, 'u1', 'a', 'https://example.com/p', ['utm_source' => '', 'utm_medium' => null], 'active', 302, null, null, 0, null);
    expect($engine->resolveDestinationUrl($emptyUtm, $request))->toBe('https://example.com/p');

    $emptyArrayUtm = new CachedLink(10, 'u10', 'aa', 'https://example.com/p', [], 'active', 302, null, null, 0, null);
    expect($engine->resolveDestinationUrl($emptyArrayUtm, $request))->toBe('https://example.com/p');

    $noUtm = new CachedLink(2, 'u2', 'b', 'https://example.com/p', null, 'active', 302, null, null, 0, null);
    expect($engine->resolveDestinationUrl($noUtm, $request))->toBe('https://example.com/p');

    $merged = new CachedLink(
        3,
        'u3',
        'c',
        'https://example.com:8443/shop?ref=partner&utm_source=old#checkout',
        ['utm_source' => 'linkxtr', 'utm_medium' => 'qr', 'utm_campaign' => null, 'utm_term' => ''],
        'active',
        302,
        null,
        null,
        0,
        null,
    );

    expect($engine->resolveDestinationUrl($merged, $request))
        ->toBe('https://example.com:8443/shop?ref=partner&utm_source=linkxtr&utm_medium=qr#checkout');

    $relative = new CachedLink(6, 'u6', 'rel', '/shop?a=1', ['utm_source' => 'rel'], 'active', 302, null, null, 0, null);
    expect($engine->resolveDestinationUrl($relative, $request))->toBe('/shop?a=1&utm_source=rel');

    $rootOnly = new CachedLink(7, 'u7', 'root', 'https://example.com', ['utm_source' => 'root'], 'active', 302, null, null, 0, null);
    expect($engine->resolveDestinationUrl($rootOnly, $request))->toBe('https://example.com?utm_source=root');

    $malformed = new CachedLink(
        4,
        'u4',
        'd',
        'http:///broken?foo=1',
        ['utm_source' => 'fallback'],
        'active',
        302,
        null,
        null,
        0,
        null,
    );
    expect($engine->resolveDestinationUrl($malformed, $request))->toBe('http:///broken?foo=1&utm_source=fallback');

    $malformedNoQuery = new CachedLink(
        5,
        'u5',
        'e',
        'http:///broken',
        ['utm_source' => 'fallback'],
        'active',
        302,
        null,
        null,
        0,
        null,
    );
    expect($engine->resolveDestinationUrl($malformedNoQuery, $request))->toBe('http:///broken?utm_source=fallback');
});

test('verifyPassword, isQrScan, and forgetCachedSlug handle all cases', function (): void {
    $engine = app(LinkRedirectionEngine::class);
    $cache = app(LinkCacheContract::class);

    $noPassword = new CachedLink(1, 'u1', 'np', 'https://example.com', null, 'active', 302, null, null, 0, null);
    $emptyPassword = new CachedLink(2, 'u2', 'ep', 'https://example.com', null, 'active', 302, null, null, 0, '');
    $withPassword = new CachedLink(3, 'u3', 'wp', 'https://example.com', null, 'active', 302, null, null, 0, bcrypt('pass123'));

    expect($engine->verifyPassword($noPassword, 'pass123'))->toBeFalse()
        ->and($engine->verifyPassword($emptyPassword, 'pass123'))->toBeFalse()
        ->and($engine->verifyPassword($withPassword, ''))->toBeFalse()
        ->and($engine->verifyPassword($withPassword, 'wrong'))->toBeFalse()
        ->and($engine->verifyPassword($withPassword, 'pass123'))->toBeTrue();

    Config::set('laravel-links.tracking.qr_query_param', 'via');
    Config::set('laravel-links.tracking.qr_query_value', 'qrcode');

    expect($engine->isQrScan(Request::create('/l/x?via=qrcode', 'GET')))->toBeTrue()
        ->and($engine->isQrScan(Request::create('/l/x?via=web', 'GET')))->toBeFalse()
        ->and($engine->isQrScan(Request::create('/l/x', 'GET')))->toBeFalse();

    $cache->put('wp', $withPassword);
    $cache->put(':wp', $withPassword);

    $engine->forgetCachedSlug('wp', '');
    expect($cache->get('wp'))->toBeNull()
        ->and($cache->get(':wp'))->not->toBeNull();

    $cache->put('wp', $withPassword);
    $cache->put('tenant-x:wp', $withPassword);

    $engine->forgetCachedSlug('wp', 'tenant-x');
    expect($cache->get('wp'))->toBeNull()
        ->and($cache->get('tenant-x:wp'))->toBeNull();
});
