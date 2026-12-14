<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Linkxtr\Links\Services\CloudflareGeoDetector;
use Linkxtr\Links\Services\GeoDetectorManager;
use Linkxtr\Links\Services\MaxMindGeoDetector;
use Linkxtr\Links\Services\NullGeoDetector;
use Tests\Support\FakeMaxMindReader;

covers([
    CloudflareGeoDetector::class,
    MaxMindGeoDetector::class,
    NullGeoDetector::class,
    GeoDetectorManager::class,
]);

test('cloudflare detector parses CF, CloudFront, and generic headers', function (): void {
    $detector = new CloudflareGeoDetector;

    $cf = $detector->detect([
        'CF-IPCountry' => ['eg'],
        'CF-IPCity' => ['  Cairo  '],
    ]);
    expect($cf->countryCode)->toBe('EG')
        ->and($cf->city)->toBe('Cairo');

    $emptyCity = $detector->detect([
        'CF-IPCountry' => 'FR',
        'CF-IPCity' => '',
    ]);
    expect($emptyCity->countryCode)->toBe('FR')
        ->and($emptyCity->city)->toBeNull();

    $nonStringCity = $detector->detect([
        'CF-IPCountry' => 'FR',
        'CF-IPCity' => 12345,
    ]);
    expect($nonStringCity->countryCode)->toBe('FR')
        ->and($nonStringCity->city)->toBeNull();

    $cloudFront = $detector->detect([
        'CloudFront-Viewer-Country' => 'us',
        'CloudFront-Viewer-City' => str_repeat('a', 150),
    ]);
    expect($cloudFront->countryCode)->toBe('US')
        ->and($cloudFront->city)->toHaveLength(100);

    $generic = $detector->detect([
        'x-country-code' => 'invalid-code',
        'x-city' => '   ',
    ]);
    expect($generic->countryCode)->toBeNull()
        ->and($generic->city)->toBeNull();

    $fallbackCity = $detector->detect([
        'x-country-code' => 'de',
        'x-city' => 'Berlin',
    ]);
    expect($fallbackCity->countryCode)->toBe('DE')
        ->and($fallbackCity->city)->toBe('Berlin');
});

test('maxmind detector handles missing paths, missing classes, failures, and valid lookups', function (): void {
    $tempFile = tempnam(sys_get_temp_dir(), 'mmdb_');
    expect($tempFile)->toBeString();

    $noIp = new MaxMindGeoDetector($tempFile, FakeMaxMindReader::class);
    expect($noIp->detect([])->countryCode)->toBeNull()
        ->and($noIp->detect([], '')->countryCode)->toBeNull();

    $noPath = new MaxMindGeoDetector(null, FakeMaxMindReader::class);
    expect($noPath->detect([], '1.2.3.4')->countryCode)->toBeNull();

    $emptyPath = new MaxMindGeoDetector('', FakeMaxMindReader::class);
    expect($emptyPath->detect([], '1.2.3.4')->countryCode)->toBeNull();

    $missingFile = new MaxMindGeoDetector('/nonexistent/path/GeoLite2.mmdb', FakeMaxMindReader::class);
    expect($missingFile->detect([], '1.2.3.4')->countryCode)->toBeNull();

    $missingClass = new MaxMindGeoDetector($tempFile);
    expect($missingClass->detect([], '1.2.3.4')->countryCode)->toBeNull();

    $nonCallableReader = new MaxMindGeoDetector($tempFile, stdClass::class);
    expect($nonCallableReader->detect([], '1.2.3.4')->countryCode)->toBeNull();

    $valid = new MaxMindGeoDetector($tempFile, FakeMaxMindReader::class);
    $geo = $valid->detect([], '8.8.8.8');
    expect($geo->countryCode)->toBe('EG')
        ->and($geo->city)->toBe('Cairo');

    FakeMaxMindReader::$countryCode = 'INVALID';
    FakeMaxMindReader::$cityName = str_repeat('x', 130);
    $normalized = $valid->detect([], '8.8.8.8');
    expect($normalized->countryCode)->toBeNull()
        ->and($normalized->city)->toHaveLength(100);

    FakeMaxMindReader::$countryCode = '  gb ';
    FakeMaxMindReader::$cityName = '   ';
    $trimmed = $valid->detect([], '8.8.8.8');
    expect($trimmed->countryCode)->toBe('GB')
        ->and($trimmed->city)->toBeNull();

    FakeMaxMindReader::$returnNonObject = true;
    expect($valid->detect([], '8.8.8.8')->countryCode)->toBeNull();

    FakeMaxMindReader::$returnNonObject = false;
    FakeMaxMindReader::$shouldThrow = true;
    expect($valid->detect([], '8.8.8.8')->countryCode)->toBeNull();

    if (is_string($tempFile) && is_file($tempFile)) {
        unlink($tempFile);
    }
});

test('null detector always returns null location', function (): void {
    $detector = new NullGeoDetector;
    $geo = $detector->detect(['CF-IPCountry' => 'US'], '1.1.1.1');

    expect($geo->countryCode)->toBeNull()
        ->and($geo->city)->toBeNull();
});

test('geo detector manager resolves configured drivers case-insensitively and delegates detect', function (): void {
    $manager = app(GeoDetectorManager::class);

    expect($manager->driver('cloudflare'))->toBeInstanceOf(CloudflareGeoDetector::class)
        ->and($manager->driver('MAXMIND'))->toBeInstanceOf(MaxMindGeoDetector::class)
        ->and($manager->driver('NULL'))->toBeInstanceOf(NullGeoDetector::class)
        ->and($manager->driver('unknown'))->toBeInstanceOf(CloudflareGeoDetector::class);

    Config::set('laravel-links.geo.driver', 'null');
    expect($manager->detect(['CF-IPCountry' => 'US'])->countryCode)->toBeNull();

    Config::set('laravel-links.geo.driver', 'cloudflare');
    expect($manager->detect(['CF-IPCountry' => 'US'])->countryCode)->toBe('US');
});
