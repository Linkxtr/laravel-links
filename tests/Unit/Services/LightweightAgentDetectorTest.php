<?php

declare(strict_types=1);

use Linkxtr\Links\Enums\DeviceType;
use Linkxtr\Links\Services\LightweightAgentDetector;

covers([LightweightAgentDetector::class]);

test('detector handles empty user agent and bots', function (): void {
    $detector = new LightweightAgentDetector;

    $empty = $detector->detect('');
    expect($empty->deviceType)->toBe(DeviceType::Other)
        ->and($empty->os)->toBeNull()
        ->and($empty->browser)->toBeNull()
        ->and($empty->isRobot)->toBeFalse();

    $bot = $detector->detect('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
    expect($bot->deviceType)->toBe(DeviceType::Bot)
        ->and($bot->os)->toBeNull()
        ->and($bot->browser)->toBeNull()
        ->and($bot->isRobot)->toBeTrue();

    expect($detector->detect('curl/8.4.0')->isRobot)->toBeTrue();
});

test('detector identifies tablet, mobile, desktop, OS, and browsers accurately', function (string $ua, DeviceType $type, ?string $os, ?string $browser): void {
    $profile = (new LightweightAgentDetector)->detect($ua);

    expect($profile->deviceType)->toBe($type)
        ->and($profile->os)->toBe($os)
        ->and($profile->browser)->toBe($browser)
        ->and($profile->isRobot)->toBeFalse();
})->with([
    'windows 10 edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Edg/120.0.0.0', DeviceType::Desktop, 'Windows 10/11', 'Edge'],
    'windows 7 opera' => ['Mozilla/5.0 (Windows NT 6.1) OPR/90.0', DeviceType::Desktop, 'Windows', 'Opera'],
    'macos safari' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1.15', DeviceType::Desktop, 'macOS', 'Safari'],
    'chromeos chrome' => ['Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 Chrome/120.0.0.0', DeviceType::Desktop, 'ChromeOS', 'Chrome'],
    'linux firefox' => ['Mozilla/5.0 (X11; Linux x86_64; rv:121.0) Gecko/20100101 Firefox/121.0', DeviceType::Desktop, 'Linux', 'Firefox'],
    'iphone mobile safari' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1', DeviceType::Mobile, 'iOS', 'Safari'],
    'android mobile chrome' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Mobile Safari/537.36 Chrome/120.0.0.0', DeviceType::Mobile, 'Android', 'Chrome'],
    'ipad tablet' => ['Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1', DeviceType::Tablet, 'iOS', 'Safari'],
    'android tablet' => ['Mozilla/5.0 (Linux; Android 13; SM-X710) AppleWebKit/537.36 Safari/537.36', DeviceType::Tablet, 'Android', 'Safari'],
    'unknown desktop agent' => ['CustomDesktopClient/1.0', DeviceType::Desktop, null, null],
]);
