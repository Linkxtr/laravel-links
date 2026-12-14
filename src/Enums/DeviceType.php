<?php

declare(strict_types=1);

namespace Linkxtr\Links\Enums;

enum DeviceType: string
{
    case Desktop = 'desktop';
    case Mobile = 'mobile';
    case Tablet = 'tablet';
    case Bot = 'bot';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Desktop => 'Desktop',
            self::Mobile => 'Mobile',
            self::Tablet => 'Tablet',
            self::Bot => 'Bot / Crawler',
            self::Other => 'Other',
        };
    }
}
