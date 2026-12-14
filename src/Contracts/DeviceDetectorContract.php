<?php

declare(strict_types=1);

namespace Linkxtr\Links\Contracts;

use Linkxtr\Links\DTOs\ClientDeviceProfile;

interface DeviceDetectorContract
{
    /**
     * Parse a User-Agent string into a normalized client device profile.
     */
    public function detect(string $userAgent): ClientDeviceProfile;
}
