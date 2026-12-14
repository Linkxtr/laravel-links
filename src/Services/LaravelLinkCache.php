<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\DTOs\CachedLink;

final class LaravelLinkCache implements LinkCacheContract
{
    public function get(string $key): ?CachedLink
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $cached = $this->store()->get($this->cacheKey($key));

        return $cached instanceof CachedLink ? $cached : null;
    }

    public function put(string $key, CachedLink $link): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        /** @var int $ttl */
        $ttl = config('laravel-links.cache.ttl_seconds', 86400);

        $this->store()->put($this->cacheKey($key), $link, $ttl);
    }

    public function forget(string $key): void
    {
        $this->store()->forget($this->cacheKey($key));
    }

    private function isEnabled(): bool
    {
        return (bool) config('laravel-links.cache.enabled', true);
    }

    private function cacheKey(string $key): string
    {
        /** @var string $prefix */
        $prefix = config('laravel-links.cache.prefix', 'laravel-links:slug:');

        return $prefix.$key;
    }

    private function store(): CacheRepository
    {
        $store = config('laravel-links.cache.store');

        return is_string($store) && $store !== ''
            ? Cache::store($store)
            : Cache::store();
    }
}
