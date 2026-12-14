<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\DTOs\CachedLink;
use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Facades\Links;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkPixel;
use Linkxtr\Links\Services\LinkAnalytics;
use Linkxtr\Links\Services\LinkManager;
use Linkxtr\Links\Services\LinkRedirectionEngine;

covers([
    LinkManager::class,
    Links::class,
]);

test('links facade creates, updates, resolves, generates short urls, and deletes links', function (): void {
    $cache = app(LinkCacheContract::class);
    $pixel1 = LinkPixel::factory()->create(['provider' => PixelProvider::Meta, 'pixel_id' => '111']);
    $pixel2 = LinkPixel::factory()->create(['provider' => PixelProvider::Snapchat, 'pixel_id' => '222']);

    $staleDto = new CachedLink(999, 'stale', 'launch', 'https://stale.example.com', null, 'active', 302, null, null, 0, null);
    $cache->put('launch', $staleDto);
    $cache->put('t1:launch', $staleDto);

    $link = Links::create([
        'slug' => 'launch',
        'destination_url' => 'https://example.com/launch',
        'password' => 'my-secret',
        'tenant_id' => 't1',
    ], [$pixel1->id]);

    expect($cache->get('launch'))->toBeNull()
        ->and($cache->get('t1:launch'))->toBeNull()
        ->and($link->password_hash)->not->toBeNull()
        ->and(Hash::check('my-secret', (string) $link->password_hash))->toBeTrue()
        ->and($link->pixels)->toHaveCount(1);

    $cache->put('launch', $link->toCachedLink());
    $cache->put('t1:launch', $link->toCachedLink());
    $cache->put('launch-v2', $link->toCachedLink());
    $cache->put('t1:launch-v2', $link->toCachedLink());

    $updated = Links::update($link, [
        'slug' => 'launch-v2',
        'destination_url' => 'https://example.com/v2',
        'password' => '',
    ], [$pixel2->id]);

    expect($cache->get('launch'))->toBeNull()
        ->and($cache->get('t1:launch'))->toBeNull()
        ->and($cache->get('launch-v2'))->toBeNull()
        ->and($cache->get('t1:launch-v2'))->toBeNull()
        ->and($updated->slug)->toBe('launch-v2')
        ->and($updated->pixels->pluck('id')->all())->toBe([$pixel2->id])
        ->and(Links::findBySlug('launch-v2', 't1')?->id)->toBe($updated->id)
        ->and(Links::findBySlug('missing', 't1'))->toBeNull();

    $openLink = Links::create([
        'slug' => 'open-link',
        'destination_url' => 'https://example.com/open',
        'password' => '',
    ]);

    $intPasswordLink = Links::create([
        'slug' => 'int-pw-link',
        'destination_url' => 'https://example.com/int-pw',
        'password' => 123,
    ]);

    expect($openLink->password_hash)->toBeNull()
        ->and($intPasswordLink->password_hash)->toBeNull()
        ->and(Links::resolve('open-link', Request::create('/l/open-link', 'GET')))
        ->toBe('https://example.com/open');

    Config::set('laravel-links.prefix', '/go/');
    Config::set('laravel-links.domain', 123);
    expect(Links::shortUrl('open-link'))->toStartWith('http://localhost/go/open-link');

    Config::set('laravel-links.domain', '');
    expect(Links::shortUrl('open-link'))->toStartWith('http://localhost/go/open-link');

    Config::set('laravel-links.prefix', '');
    Config::set('laravel-links.domain', 'sho.rt/');
    expect(Links::shortUrl('open-link'))->toBe('https://sho.rt/open-link');

    $unsaved = new Link(['slug' => 'unsaved', 'destination_url' => 'https://example.com']);

    expect(Links::analytics())->toBeInstanceOf(LinkAnalytics::class)
        ->and(Links::redirection())->toBeInstanceOf(LinkRedirectionEngine::class)
        ->and(Links::renderPixels([new PixelPayload(1, 'M', PixelProvider::Meta, '999')]))->toContain('fbq')
        ->and(Links::delete($openLink))->toBeTrue()
        ->and(Links::delete($unsaved))->toBeFalse();
});
