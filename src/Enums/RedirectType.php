<?php

declare(strict_types=1);

namespace Linkxtr\Links\Enums;

enum RedirectType: int
{
    case Permanent301 = 301;
    case Found302 = 302;
    case Temporary307 = 307;
    case Permanent308 = 308;

    public function label(): string
    {
        return match ($this) {
            self::Permanent301 => '301 - Permanent Redirect',
            self::Found302 => '302 - Temporary Redirect (Found)',
            self::Temporary307 => '307 - Temporary Redirect (Method Preserved)',
            self::Permanent308 => '308 - Permanent Redirect (Method Preserved)',
        };
    }
}
