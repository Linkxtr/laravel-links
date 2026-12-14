<?php

declare(strict_types=1);

namespace Linkxtr\Links\Enums;

enum PixelProvider: string
{
    case Meta = 'meta';
    case TikTok = 'tiktok';
    case Ga4 = 'ga4';
    case Snapchat = 'snapchat';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Meta => 'Meta Pixel',
            self::TikTok => 'TikTok Pixel',
            self::Ga4 => 'Google Analytics 4',
            self::Snapchat => 'Snapchat Pixel',
            self::Custom => 'Custom Script',
        };
    }
}
