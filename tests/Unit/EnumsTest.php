<?php

declare(strict_types=1);

use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Enums\LinkStatus;
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Enums\RedirectType;

covers([
    LinkStatus::class,
    RedirectType::class,
    DeviceType::class,
    PixelProvider::class,
]);

test('link status enum values and labels', function (): void {
    expect(LinkStatus::Active->value)->toBe('active')
        ->and(LinkStatus::Paused->value)->toBe('paused')
        ->and(LinkStatus::Archived->value)->toBe('archived')
        ->and(LinkStatus::Active->label())->toBe('Active')
        ->and(LinkStatus::Paused->label())->toBe('Paused')
        ->and(LinkStatus::Archived->label())->toBe('Archived');
});

test('redirect type enum values and labels', function (): void {
    expect(RedirectType::Permanent301->value)->toBe(301)
        ->and(RedirectType::Found302->value)->toBe(302)
        ->and(RedirectType::Temporary307->value)->toBe(307)
        ->and(RedirectType::Permanent308->value)->toBe(308)
        ->and(RedirectType::Permanent301->label())->toBe('301 - Permanent Redirect')
        ->and(RedirectType::Found302->label())->toBe('302 - Temporary Redirect (Found)')
        ->and(RedirectType::Temporary307->label())->toBe('307 - Temporary Redirect (Method Preserved)')
        ->and(RedirectType::Permanent308->label())->toBe('308 - Permanent Redirect (Method Preserved)');
});

test('device type enum values and labels', function (): void {
    expect(DeviceType::Desktop->value)->toBe('desktop')
        ->and(DeviceType::Mobile->value)->toBe('mobile')
        ->and(DeviceType::Tablet->value)->toBe('tablet')
        ->and(DeviceType::Bot->value)->toBe('bot')
        ->and(DeviceType::Other->value)->toBe('other')
        ->and(DeviceType::Desktop->label())->toBe('Desktop')
        ->and(DeviceType::Mobile->label())->toBe('Mobile')
        ->and(DeviceType::Tablet->label())->toBe('Tablet')
        ->and(DeviceType::Bot->label())->toBe('Bot / Crawler')
        ->and(DeviceType::Other->label())->toBe('Other');
});

test('pixel provider enum values and labels', function (): void {
    expect(PixelProvider::Meta->value)->toBe('meta')
        ->and(PixelProvider::TikTok->value)->toBe('tiktok')
        ->and(PixelProvider::Ga4->value)->toBe('ga4')
        ->and(PixelProvider::Snapchat->value)->toBe('snapchat')
        ->and(PixelProvider::Custom->value)->toBe('custom')
        ->and(PixelProvider::Meta->label())->toBe('Meta Pixel')
        ->and(PixelProvider::TikTok->label())->toBe('TikTok Pixel')
        ->and(PixelProvider::Ga4->label())->toBe('Google Analytics 4')
        ->and(PixelProvider::Snapchat->label())->toBe('Snapchat Pixel')
        ->and(PixelProvider::Custom->label())->toBe('Custom Script');
});
