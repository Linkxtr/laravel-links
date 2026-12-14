# Linkxtr Laravel Links

[![Latest Version on Packagist](https://img.shields.io/packagist/v/linkxtr/laravel-links.svg?style=flat-square)](https://packagist.org/packages/linkxtr/laravel-links)
[![PHP Version](https://img.shields.io/packagist/php-v/linkxtr/laravel-links.svg?style=flat-square)](https://packagist.org/packages/linkxtr/laravel-links)
[![Laravel Version](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20?style=flat-square&logo=laravel)](https://packagist.org/packages/linkxtr/laravel-links)
[![Tests](https://img.shields.io/github/actions/workflow/status/Linkxtr/laravel-links/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/Linkxtr/laravel-links/actions/workflows/tests.yml)
[![Code Coverage](https://img.shields.io/badge/coverage-100%25-brightgreen?style=flat-square)](https://github.com/Linkxtr/laravel-links)
[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-level%20max-blue?style=flat-square)](https://github.com/Linkxtr/laravel-links)
[![License](https://img.shields.io/packagist/l/linkxtr/laravel-links.svg?style=flat-square)](https://packagist.org/packages/linkxtr/laravel-links)

**`linkxtr/laravel-links`** is a headless short links, retargeting pixels, and funnel analytics engine for **Laravel 12 & 13** (PHP 8.3–8.6). It powers sub-5ms cache-first redirects, XSS-hardened pixel bridges, privacy-preserving salted IP analytics, GeoIP/device resolution, and portable cross-database funnel reporting across SQLite, MySQL, MariaDB, PostgreSQL, and SQL Server.

---

## Features

- **Headless Short Link Lifecycle**: Cache-first slug resolution (`301`, `302`, `307`, `308`), scheduled expiration (`expires_at`), click caps (`max_clicks`), and session-backed password challenges.
- **Clean UTM Parameter Merging**: Appends configured UTM parameters while preserving existing destination query parameters and `#fragments`.
- **Retargeting Pixel Bridge**: Built-in support for **Meta**, **TikTok**, **GA4**, **Snapchat**, and gated **Custom** scripts with `JSON_HEX_*` XSS protection, configurable `delay_ms`, and `<meta http-equiv="refresh">` fallback.
- **Privacy-First Click Analytics**: Asynchronous `ProcessLinkClickJob` with monthly rotating HMAC-SHA256 IP hashing, atomic `clicks_count` increments, and `?src=qr` scan attribution.
- **GeoIP & Device Detection**: Built-in `cloudflare` (`CF-IPCountry`), optional `maxmind` (`.mmdb`), and `null` GeoIP drivers plus lightweight User-Agent device/OS/browser/bot detection.
- **Cross-DB Analytics Engine**: Portable `clicksPerDay()`, `countryByLinkMatrix()`, and `campaignFunnelComparison()` queries without dialect lock-in.
- **Optional Multi-Tenancy & Ownership**: Configurable `tenancy.column` scoping and polymorphic `owner_type` / `owner_id` relationships.
- **Multi-Runtime Spec**: Exact cross-language behavioral parity documented in [`SPEC.md`](SPEC.md).

---

## Installation

```bash
composer require linkxtr/laravel-links
```

Publish the configuration, migrations, and optional Blade views:

```bash
php artisan vendor:publish --tag=laravel-links-config
php artisan vendor:publish --tag=laravel-links-migrations
php artisan migrate
```

Optionally publish the views (`pixel-bridge.blade.php` and `password-challenge.blade.php`):

```bash
php artisan vendor:publish --tag=laravel-links-views
```

---

## Quickstart

### Creating & Managing Short Links

```php
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Enums\RedirectType;
use Linkxtr\Links\Facades\Links;
use Linkxtr\Links\Models\LinkPixel;

$pixel = LinkPixel::query()->create([
    'name' => 'Main Meta Pixel',
    'provider' => PixelProvider::Meta,
    'pixel_id' => '123456789012345',
]);

$link = Links::create([
    'slug' => 'spring-launch',
    'destination_url' => 'https://example.com/pricing?plan=pro',
    'utm_params' => [
        'utm_source' => 'newsletter',
        'utm_medium' => 'email',
        'utm_campaign' => 'spring',
    ],
    'redirect_type' => RedirectType::Permanent301,
], [$pixel->id]);

$shortUrl = Links::shortUrl($link->slug); // https://your-app.com/l/spring-launch
```

### Funnel & Geo Analytics

```php
use Linkxtr\Links\Facades\Links;

$daily = Links::analytics()->clicksPerDay(linkId: $link->id);
$matrix = Links::analytics()->countryByLinkMatrix(linkId: $link->id);
$funnels = Links::analytics()->campaignFunnelComparison();
```

### Configuration Highlights (`config/laravel-links.php`)

- `routes_enabled`: Toggle automatic `/l/{slug}` and `/l/{slug}/verify` route registration.
- `prefix` / `domain` / `middleware`: Customize redirect URL routing.
- `tenancy.column` / `tenancy.owner_enabled`: Enable tenant isolation and polymorphic ownership.
- `geo.driver`: `'cloudflare'`, `'maxmind'`, or `'null'`.
- `pixels.delay_ms` / `pixels.allow_custom_scripts`: Configure interstitial delay and custom script gating.
- `cache.store` / `cache.prefix` / `cache.ttl_seconds`: Configure cache storage.

---

## Quality & Testing

```bash
composer test:lint
composer test:refactor
composer test:types
composer test:type-coverage
composer test:unit
composer mutate
```

---

## License

The MIT License (MIT). Please see [LICENSE](LICENSE) for more information.
