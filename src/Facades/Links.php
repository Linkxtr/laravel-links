<?php

declare(strict_types=1);

namespace Linkxtr\Links\Facades;

use Illuminate\Support\Facades\Facade;
use Linkxtr\Links\Services\LinkManager;

/**
 * @mixin LinkManager
 *
 * @see LinkManager
 */
final class Links extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'laravel-links';
    }
}
