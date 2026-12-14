<?php

declare(strict_types=1);

namespace Linkxtr\Links\Contracts;

use Linkxtr\Links\DTOs\GeoLocation;

interface GeoDetectorContract
{
    /**
     * Resolve geographic location from request headers and optional client IP address.
     *
     * @param  array<string, mixed>  $headers
     */
    public function detect(array $headers, ?string $ipAddress = null): GeoLocation;
}
