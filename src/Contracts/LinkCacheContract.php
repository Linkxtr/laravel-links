<?php

declare(strict_types=1);

namespace Linkxtr\Links\Contracts;

use Linkxtr\Links\DTOs\CachedLink;

interface LinkCacheContract
{
    /**
     * Retrieve a cached link representation by its lookup key (slug or tenant-scoped slug).
     */
    public function get(string $key): ?CachedLink;

    /**
     * Store a cached link representation under the given lookup key.
     */
    public function put(string $key, CachedLink $link): void;

    /**
     * Remove a cached link representation by its lookup key.
     */
    public function forget(string $key): void;
}
