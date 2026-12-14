<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\DTOs\GeoLocation;

final class NullGeoDetector implements GeoDetectorContract
{
    /**
     * @param  array<string, mixed>  $headers
     */
    public function detect(array $headers, ?string $ipAddress = null): GeoLocation
    {
        return new GeoLocation(null, null);
    }
}
