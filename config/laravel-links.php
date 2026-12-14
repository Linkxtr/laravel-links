<?php

declare(strict_types=1);

return [
    /*
     * Whether the package should automatically register the public redirect
     * and password challenge routes.
     */
    'routes_enabled' => env('LARAVEL_LINKS_ROUTES_ENABLED', true),

    /*
     * The URL prefix used for resolving short link redirections.
     * Example: https://example.com/l/{slug}
     */
    'prefix' => env('LARAVEL_LINKS_PREFIX', 'l'),

    /*
     * Optional dedicated domain or subdomain for short links.
     * When null, short links are bound to the default application domain.
     */
    'domain' => env('LARAVEL_LINKS_DOMAIN'),

    /*
     * Route middleware applied to public short link redirect routes.
     */
    'middleware' => ['web'],

    /*
     * Default HTTP redirect status code when none is explicitly set on a Link.
     * Supported: 301, 302, 307, 308.
     */
    'default_redirect_type' => 302,

    /*
     * Optional multi-tenancy and polymorphic owner configuration.
     */
    'tenancy' => [
        'column' => env('LARAVEL_LINKS_TENANCY_COLUMN'),
        'owner_enabled' => (bool) env('LARAVEL_LINKS_OWNER_ENABLED', false),
    ],

    /*
     * GeoIP driver configuration ('cloudflare' | 'maxmind' | 'null').
     */
    'geo' => [
        'driver' => env('LARAVEL_LINKS_GEO_DRIVER', 'cloudflare'),
        'maxmind_database_path' => env('LARAVEL_LINKS_MAXMIND_DATABASE_PATH'),
    ],

    /*
     * Retargeting pixel bridge configuration.
     */
    'pixels' => [
        'delay_ms' => (int) env('LARAVEL_LINKS_PIXEL_DELAY_MS', 250),
        'allow_custom_scripts' => (bool) env('LARAVEL_LINKS_ALLOW_CUSTOM_SCRIPTS', false),
    ],

    /*
     * Cache configuration for low-latency short link resolution.
     */
    'cache' => [
        'enabled' => (bool) env('LARAVEL_LINKS_CACHE_ENABLED', true),
        'store' => env('LARAVEL_LINKS_CACHE_STORE'),
        'prefix' => env('LARAVEL_LINKS_CACHE_PREFIX', 'laravel-links:slug:'),
        'ttl_seconds' => (int) env('LARAVEL_LINKS_CACHE_TTL', 86400),
    ],

    /*
     * Privacy configuration for irreversible visitor IP hashing.
     */
    'privacy' => [
        'ip_hash_salt' => env('LARAVEL_LINKS_IP_HASH_SALT'),
    ],

    /*
     * Query parameter attribution for QR code scans.
     */
    'tracking' => [
        'qr_query_param' => env('LARAVEL_LINKS_QR_QUERY_PARAM', 'src'),
        'qr_query_value' => env('LARAVEL_LINKS_QR_QUERY_VALUE', 'qr'),
    ],

    /*
     * Queue configuration for asynchronous click ingestion.
     */
    'queue' => [
        'connection' => env('LARAVEL_LINKS_QUEUE_CONNECTION'),
        'name' => env('LARAVEL_LINKS_QUEUE_NAME'),
    ],

    /*
     * Configurable database table names.
     */
    'table_names' => [
        'links' => 'links',
        'link_campaigns' => 'link_campaigns',
        'link_pixels' => 'link_pixels',
        'link_pixel' => 'link_pixel',
        'link_clicks' => 'link_clicks',
    ],
];
