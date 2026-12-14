<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Linkxtr\Links\Contracts\DeviceDetectorContract;
use Linkxtr\Links\DTOs\ClientDeviceProfile;
use Linkxtr\Links\Enums\DeviceType;

final class LightweightAgentDetector implements DeviceDetectorContract
{
    /**
     * Fast in-memory User-Agent parser for device type, OS, browser, and bot detection.
     */
    public function detect(string $userAgent): ClientDeviceProfile
    {
        if ($userAgent === '') {
            return new ClientDeviceProfile(DeviceType::Other, null, null, false);
        }

        if ($this->isBot($userAgent)) {
            return new ClientDeviceProfile(DeviceType::Bot, null, null, true);
        }

        return new ClientDeviceProfile(
            $this->detectDeviceType($userAgent),
            $this->detectOperatingSystem($userAgent),
            $this->detectBrowser($userAgent),
            false,
        );
    }

    private function isBot(string $userAgent): bool
    {
        $botRegex = '/(bot|crawler|spider|slurp|facebookexternalhit|twitterbot|slackbot|whatsapp|telegrambot|curl|wget|python|guzzle)/i';

        return preg_match($botRegex, $userAgent) === 1;
    }

    private function detectDeviceType(string $userAgent): DeviceType
    {
        if (preg_match('/(ipad|tablet|(android(?!.*mobile))|(windows(?!.*phone)(.*touch))|kindle|playbook|silk)/i', $userAgent) === 1) {
            return DeviceType::Tablet;
        }

        if (preg_match('/(mobile|iphone|ipod|android.*mobile|blackberry|bb10|windows phone|opera mini|iemobile)/i', $userAgent) === 1) {
            return DeviceType::Mobile;
        }

        return DeviceType::Desktop;
    }

    private function detectOperatingSystem(string $userAgent): ?string
    {
        return match (true) {
            preg_match('/windows nt 10/i', $userAgent) === 1 => 'Windows 10/11',
            preg_match('/windows nt/i', $userAgent) === 1 => 'Windows',
            preg_match('/(iphone|ipad|ipod)/i', $userAgent) === 1 => 'iOS',
            preg_match('/android/i', $userAgent) === 1 => 'Android',
            preg_match('/macintosh|mac os x/i', $userAgent) === 1 => 'macOS',
            preg_match('/cros/i', $userAgent) === 1 => 'ChromeOS',
            preg_match('/linux/i', $userAgent) === 1 => 'Linux',
            default => null,
        };
    }

    private function detectBrowser(string $userAgent): ?string
    {
        return match (true) {
            preg_match('/edg/i', $userAgent) === 1 => 'Edge',
            preg_match('/opr|opera/i', $userAgent) === 1 => 'Opera',
            preg_match('/chrome|crios/i', $userAgent) === 1 => 'Chrome',
            preg_match('/firefox|fxios/i', $userAgent) === 1 => 'Firefox',
            preg_match('/safari/i', $userAgent) === 1 => 'Safari',
            default => null,
        };
    }
}
