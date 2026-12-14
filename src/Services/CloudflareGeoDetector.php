<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\DTOs\GeoLocation;

final class CloudflareGeoDetector implements GeoDetectorContract
{
    /**
     * Detect country code and city from proxy/CDN headers (Cloudflare, CloudFront, etc.).
     *
     * @param  array<string, mixed>  $headers
     */
    public function detect(array $headers, ?string $ipAddress = null): GeoLocation
    {
        $normalized = [];

        foreach ($headers as $key => $value) {
            $normalized[strtolower($key)] = is_array($value) ? ($value[0] ?? null) : $value;
        }

        $country = $normalized['cf-ipcountry']
            ?? $normalized['cloudfront-viewer-country']
            ?? $normalized['x-country-code']
            ?? null;

        $city = $normalized['cf-ipcity']
            ?? $normalized['cloudfront-viewer-city']
            ?? $normalized['x-city']
            ?? null;

        $countryCode = is_string($country) && preg_match('/^[A-Za-z]{2}$/', $country) === 1
            ? strtoupper($country)
            : null;

        $trimmedCity = is_string($city) ? trim($city) : '';
        $cityName = $trimmedCity !== ''
            ? substr($trimmedCity, 0, 100)
            : null;

        return new GeoLocation($countryCode, $cityName);
    }
}
