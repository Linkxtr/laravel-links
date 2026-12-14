<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\DTOs\GeoLocation;

final readonly class GeoDetectorManager implements GeoDetectorContract
{
    public function __construct(
        private CloudflareGeoDetector $cloudflareDetector,
        private MaxMindGeoDetector $maxMindDetector,
        private NullGeoDetector $nullDetector,
    ) {}

    public function driver(?string $name = null): GeoDetectorContract
    {
        $configured = config('laravel-links.geo.driver', 'cloudflare');
        $resolved = $name ?? (is_string($configured) ? $configured : 'cloudflare');

        return match (strtolower($resolved)) {
            'maxmind' => $this->maxMindDetector,
            'null' => $this->nullDetector,
            default => $this->cloudflareDetector,
        };
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    public function detect(array $headers, ?string $ipAddress = null): GeoLocation
    {
        return $this->driver()->detect($headers, $ipAddress);
    }
}
