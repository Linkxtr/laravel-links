<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Linkxtr\Links\DTOs\PixelPayload;
use Linkxtr\Links\Models\Link;

final readonly class LinkManager
{
    public function __construct(
        private LinkRedirectionEngine $redirectionEngine,
        private LinkAnalytics $analyticsService,
        private PixelScriptRenderer $pixelRenderer,
    ) {}

    /**
     * Create a new short link and optionally attach retargeting pixels.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $pixelIds
     */
    public function create(array $attributes, array $pixelIds = []): Link
    {
        $normalized = $this->normalizePasswordAttribute($attributes);

        /** @var Link $link */
        $link = Link::query()->create($normalized);

        if ($pixelIds !== []) {
            $link->pixels()->sync($pixelIds);
        }

        return $link->refresh();
    }

    /**
     * Update an existing short link and optionally sync attached retargeting pixels.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $pixelIds
     */
    public function update(Link $link, array $attributes, ?array $pixelIds = null): Link
    {
        $originalSlug = $link->slug;
        $originalTenant = $link->resolveTenantId();
        $normalized = $this->normalizePasswordAttribute($attributes);

        $link->update($normalized);

        if ($pixelIds !== null) {
            $link->pixels()->sync($pixelIds);
        }

        $this->redirectionEngine->forgetCachedSlug($originalSlug, $originalTenant);

        return $link->refresh();
    }

    public function delete(Link $link): bool
    {
        return $link->delete() === true;
    }

    public function findBySlug(string $slug, ?string $tenantId = null): ?Link
    {
        $query = Link::query()->where('slug', $slug);

        /** @var Link|null $link */
        $link = Link::applyTenantFilter($query, $tenantId)->first();

        return $link;
    }

    public function resolve(string $slug, Request $request, ?string $tenantId = null): string
    {
        $cachedLink = $this->redirectionEngine->resolveBySlug($slug, $tenantId);

        return $this->redirectionEngine->resolveDestinationUrl($cachedLink, $request);
    }

    public function shortUrl(string $slug): string
    {
        /** @var string $prefix */
        $prefix = config('laravel-links.prefix', 'l');
        $trimmedPrefix = trim($prefix, '/');
        $path = $trimmedPrefix === '' ? $slug : "{$trimmedPrefix}/{$slug}";

        /** @var string|null $domain */
        $domain = config('laravel-links.domain');

        if (is_string($domain) && $domain !== '') {
            return 'https://'.rtrim($domain, '/').'/'.$path;
        }

        return url($path);
    }

    public function analytics(): LinkAnalytics
    {
        return $this->analyticsService;
    }

    public function redirection(): LinkRedirectionEngine
    {
        return $this->redirectionEngine;
    }

    /**
     * @param  list<PixelPayload>  $pixels
     */
    public function renderPixels(array $pixels, ?bool $allowCustomScripts = null): string
    {
        return $this->pixelRenderer->renderAll($pixels, $allowCustomScripts);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalizePasswordAttribute(array $attributes): array
    {
        if (isset($attributes['password']) && is_string($attributes['password']) && $attributes['password'] !== '') {
            $attributes['password_hash'] = Hash::make($attributes['password']);
        }

        unset($attributes['password']);

        return $attributes;
    }
}
