<?php

declare(strict_types=1);

use Linkxtr\Links\Contracts\DeviceDetectorContract;
use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Jobs\ProcessLinkClickJob;
use Linkxtr\Links\Models\Link;
use Linkxtr\Links\Models\LinkCampaign;
use Linkxtr\Links\Models\LinkClick;

covers([ProcessLinkClickJob::class]);

test('process link click job persists click analytics, increments count, and invalidates limited cache', function (): void {
    $campaign = LinkCampaign::factory()->create(['tenant_id' => 't1']);
    $link = Link::factory()->create([
        'slug' => 'limited-job',
        'campaign_id' => $campaign->id,
        'tenant_id' => 't1',
        'max_clicks' => 5,
        'clicks_count' => 0,
    ]);

    $cache = app(LinkCacheContract::class);
    $cached = $link->toCachedLink();
    $cache->put('limited-job', $cached);
    $cache->put('t1:limited-job', $cached);

    $job = new ProcessLinkClickJob([
        'link_id' => $link->id,
        'slug' => 'limited-job',
        'campaign_id' => $campaign->id,
        'tenant_id' => 't1',
        'max_clicks' => 5,
        'ip_hash' => hash('sha256', '1.2.3.4'),
        'ip_address' => '1.2.3.4',
        'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1',
        'headers' => ['CF-IPCountry' => 'US', 'CF-IPCity' => 'Austin'],
        'referrer' => 'https://WWW.Google.com/search?q=linkxtr',
        'is_qr_scan' => true,
        'clicked_at' => '2026-12-14T12:00:00+00:00',
    ]);

    $job->handle(
        app(GeoDetectorContract::class),
        app(DeviceDetectorContract::class),
        $cache,
    );

    $click = LinkClick::query()->firstOrFail();
    expect($click->link_id)->toBe($link->id)
        ->and($click->campaign_id)->toBe($campaign->id)
        ->and($click->tenant_id)->toBe('t1')
        ->and($click->country_code)->toBe('US')
        ->and($click->city)->toBe('Austin')
        ->and($click->device_type)->toBe(DeviceType::Mobile)
        ->and($click->os)->toBe('iOS')
        ->and($click->browser)->toBe('Safari')
        ->and($click->referrer_domain)->toBe('www.google.com')
        ->and($click->referrer_url)->toBe('https://WWW.Google.com/search?q=linkxtr')
        ->and($click->is_robot)->toBeFalse()
        ->and($click->is_qr_scan)->toBeTrue()
        ->and($link->refresh()->clicks_count)->toBe(1)
        ->and($cache->get('limited-job'))->toBeNull()
        ->and($cache->get('t1:limited-job'))->toBeNull();
});

test('process link click job handles bot agents, empty referrers, and empty tenant id cleanly', function (): void {
    $link = Link::factory()->create(['slug' => 'unlimited-job', 'max_clicks' => null]);
    $cache = app(LinkCacheContract::class);
    $cache->put('unlimited-job', $link->toCachedLink());

    $job = new ProcessLinkClickJob([
        'link_id' => $link->id,
        'slug' => 'unlimited-job',
        'campaign_id' => null,
        'tenant_id' => null,
        'max_clicks' => null,
        'ip_hash' => hash('sha256', '5.6.7.8'),
        'ip_address' => null,
        'user_agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)',
        'headers' => [],
        'referrer' => '/relative-path',
        'is_qr_scan' => false,
        'clicked_at' => '2026-12-14T12:00:00+00:00',
    ]);

    $job->handle(
        app(GeoDetectorContract::class),
        app(DeviceDetectorContract::class),
        $cache,
    );

    $click = LinkClick::query()->firstOrFail();
    expect($click->referrer_domain)->toBeNull()
        ->and($click->referrer_url)->toBe('/relative-path')
        ->and($click->device_type)->toBe(DeviceType::Bot)
        ->and($click->is_robot)->toBeTrue()
        ->and($cache->get('unlimited-job'))->not->toBeNull();

    $limitedEmptyTenant = Link::factory()->create(['slug' => 'empty-tenant', 'max_clicks' => 2]);
    $cache->put('empty-tenant', $limitedEmptyTenant->toCachedLink());
    $cache->put(':empty-tenant', $limitedEmptyTenant->toCachedLink());

    $emptyTenantJob = new ProcessLinkClickJob([
        'link_id' => $limitedEmptyTenant->id,
        'slug' => 'empty-tenant',
        'campaign_id' => null,
        'tenant_id' => '',
        'max_clicks' => 2,
        'ip_hash' => hash('sha256', '9.9.9.9'),
        'ip_address' => null,
        'user_agent' => null,
        'headers' => [],
        'referrer' => null,
        'is_qr_scan' => false,
        'clicked_at' => '2026-12-14T12:00:00+00:00',
    ]);

    $emptyTenantJob->handle(
        app(GeoDetectorContract::class),
        app(DeviceDetectorContract::class),
        $cache,
    );

    $latestClick = LinkClick::query()->latest('id')->firstOrFail();

    expect(LinkClick::query()->count())->toBe(2)
        ->and($latestClick->referrer_domain)->toBeNull()
        ->and($latestClick->device_type)->toBe(DeviceType::Other)
        ->and($cache->get('empty-tenant'))->toBeNull()
        ->and($cache->get(':empty-tenant'))->not->toBeNull();
});
