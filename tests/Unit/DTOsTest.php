<?php

declare(strict_types=1);

use Carbon\Carbon;
use Linkxtr\Links\DTOs\CachedLink;
use Linkxtr\Links\DTOs\CampaignFunnelSummary;
use Linkxtr\Links\DTOs\ClientDeviceProfile;
use Linkxtr\Links\DTOs\CountryLinkMatrixRow;
use Linkxtr\Links\DTOs\DailyClicksPoint;
use Linkxtr\Links\DTOs\GeoLocation;
use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Enums\PixelProvider;

covers([
    CachedLink::class,
    GeoLocation::class,
    ClientDeviceProfile::class,
    PixelPayload::class,
    DailyClicksPoint::class,
    CountryLinkMatrixRow::class,
    CampaignFunnelSummary::class,
]);

test('cached link helper methods handle exact boundaries', function (): void {
    Carbon::setTestNow('2026-12-14 12:00:00');
    $nowTs = Carbon::now()->getTimestamp();

    $pixel = new PixelPayload(1, 'Meta Main', PixelProvider::Meta, '12345');

    $activeLink = new CachedLink(
        id: 1,
        uuid: 'uuid-1',
        slug: 'promo',
        destinationUrl: 'https://example.com',
        utmParams: ['utm_source' => 'x'],
        status: 'active',
        redirectType: 302,
        expiresAtTimestamp: $nowTs + 1,
        maxClicks: 5,
        clicksCount: 4,
        passwordHash: 'hashed',
        campaignId: 10,
        tenantId: 't1',
        pixels: [$pixel],
    );

    expect($activeLink->isActive())->toBeTrue()
        ->and($activeLink->isExpired())->toBeFalse()
        ->and($activeLink->isLimitReached())->toBeFalse()
        ->and($activeLink->isPasswordProtected())->toBeTrue()
        ->and($activeLink->hasPixels())->toBeTrue();

    $expiredExact = new CachedLink(
        id: 2,
        uuid: 'uuid-2',
        slug: 'expired',
        destinationUrl: 'https://example.com',
        utmParams: null,
        status: 'paused',
        redirectType: 301,
        expiresAtTimestamp: $nowTs,
        maxClicks: 5,
        clicksCount: 5,
        passwordHash: '',
    );

    expect($expiredExact->isActive())->toBeFalse()
        ->and($expiredExact->isExpired())->toBeTrue()
        ->and($expiredExact->isLimitReached())->toBeTrue()
        ->and($expiredExact->isPasswordProtected())->toBeFalse()
        ->and($expiredExact->hasPixels())->toBeFalse();

    $noLimits = new CachedLink(
        id: 3,
        uuid: 'uuid-3',
        slug: 'open',
        destinationUrl: 'https://example.com',
        utmParams: null,
        status: 'active',
        redirectType: 302,
        expiresAtTimestamp: null,
        maxClicks: null,
        clicksCount: 99,
        passwordHash: null,
    );

    expect($noLimits->isExpired())->toBeFalse()
        ->and($noLimits->isLimitReached())->toBeFalse()
        ->and($noLimits->isPasswordProtected())->toBeFalse();

    Carbon::setTestNow();
});

test('value DTOs expose expected readonly properties', function (): void {
    $geo = new GeoLocation('US', 'New York');
    $device = new ClientDeviceProfile(DeviceType::Mobile, 'iOS', 'Safari', false);
    $pixel = new PixelPayload(2, 'Custom', PixelProvider::Custom, 'c-1', '<script></script>');
    $daily = new DailyClicksPoint('2026-12-14', 10, 7, 3);
    $matrix = new CountryLinkMatrixRow('US', 1, 'promo', 10, 7);
    $funnel = new CampaignFunnelSummary(1, 'Launch', 'launch', 3, 25, 18, 5, 20, 5);

    expect($geo->countryCode)->toBe('US')
        ->and($geo->city)->toBe('New York')
        ->and($device->deviceType)->toBe(DeviceType::Mobile)
        ->and($device->os)->toBe('iOS')
        ->and($device->browser)->toBe('Safari')
        ->and($device->isRobot)->toBeFalse()
        ->and($pixel->customScript)->toBe('<script></script>')
        ->and($daily->date)->toBe('2026-12-14')
        ->and($daily->qrScans)->toBe(3)
        ->and($matrix->slug)->toBe('promo')
        ->and($funnel->humanClicks)->toBe(20)
        ->and($funnel->botClicks)->toBe(5);
});
