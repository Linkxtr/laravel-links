<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Linkxtr\Links\Contracts\LinkCacheContract;
use Linkxtr\Links\DTOs\CachedLink;
use Linkxtr\Links\Exceptions\LinkExpiredException;
use Linkxtr\Links\Exceptions\LinkLimitReachedException;
use Linkxtr\Links\Exceptions\LinkNotFoundException;
use Linkxtr\Links\Exceptions\LinkPasswordRequiredException;
use Linkxtr\Links\Models\Link;

final readonly class LinkRedirectionEngine
{
    public function __construct(
        private LinkCacheContract $cache,
    ) {}

    public function resolveBySlug(string $slug, ?string $tenantId = null): CachedLink
    {
        $cacheKey = $this->buildCacheKey($slug, $tenantId);
        $cachedLink = $this->cache->get($cacheKey);

        if ($cachedLink instanceof CachedLink) {
            return $cachedLink;
        }

        $query = Link::query()
            ->with('pixels')
            ->where('slug', $slug);

        /** @var Link|null $link */
        $link = Link::applyTenantFilter($query, $tenantId)->first();

        if (! $link instanceof Link) {
            throw new LinkNotFoundException("Short link not found for slug: {$slug}");
        }

        $cachedLink = $link->toCachedLink();
        $this->cache->put($cacheKey, $cachedLink);

        return $cachedLink;
    }

    public function resolveDestinationUrl(CachedLink $link, Request $request): string
    {
        if (! $link->isActive() || $link->isExpired()) {
            throw new LinkExpiredException('This short link has expired or is inactive.');
        }

        if ($link->isLimitReached()) {
            throw new LinkLimitReachedException('This short link has reached its maximum click limit.');
        }

        if ($link->isPasswordProtected()) {
            $sessionKey = $this->passwordSessionKey($link->uuid);
            if (! $request->hasSession() || $request->session()->get($sessionKey) !== true) {
                throw new LinkPasswordRequiredException('Password required to access this destination.');
            }
        }

        return $this->mergeUtmParameters($link->destinationUrl, $link->utmParams);
    }

    public function verifyPassword(CachedLink $link, string $plainPassword): bool
    {
        return Hash::check($plainPassword, $link->passwordHash ?? '');
    }

    public function passwordSessionKey(string $uuid): string
    {
        return 'laravel_links_auth_'.$uuid;
    }

    public function isQrScan(Request $request): bool
    {
        /** @var string $param */
        $param = config('laravel-links.tracking.qr_query_param', 'src');
        /** @var string $expected */
        $expected = config('laravel-links.tracking.qr_query_value', 'qr');

        $value = $request->query($param);

        return is_string($value) && $value === $expected;
    }

    public function forgetCachedSlug(string $slug, ?string $tenantId = null): void
    {
        $this->cache->forget($slug);
        $scopedKey = $this->buildCacheKey($slug, $tenantId);

        if ($scopedKey !== $slug) {
            $this->cache->forget($scopedKey);
        }
    }

    /**
     * @param  array<string, string|null>|null  $utmParams
     */
    private function mergeUtmParameters(string $url, ?array $utmParams): string
    {
        if ($utmParams === null || $utmParams === []) {
            return $url;
        }

        $filteredUtm = array_filter(
            $utmParams,
            static fn (?string $value): bool => $value !== null && $value !== '',
        );

        if ($filteredUtm === []) {
            return $url;
        }

        $parts = parse_url($url);

        if ($parts === false) {
            $separator = str_contains($url, '?') ? '&' : '?';

            return $url.$separator.http_build_query($filteredUtm);
        }

        $existingParams = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $existingParams);
        }

        $mergedParams = array_merge($existingParams, $filteredUtm);

        return $this->rebuildUrl($parts, $mergedParams);
    }

    /**
     * @param  array<string, int|string>  $parts
     * @param  array<int|string, mixed>  $queryParams
     */
    private function rebuildUrl(array $parts, array $queryParams): string
    {
        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';
        $query = '?'.http_build_query($queryParams);
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        return $scheme.$host.$port.$path.$query.$fragment;
    }

    private function buildCacheKey(string $slug, ?string $tenantId): string
    {
        if ($tenantId !== null && $tenantId !== '') {
            return $tenantId.':'.$slug;
        }

        return $slug;
    }
}
