# Linkxtr Laravel Links

[![Latest Version on Packagist](https://img.shields.io/packagist/v/linkxtr/laravel-links.svg?style=flat-square)](https://packagist.org/packages/linkxtr/laravel-links)
[![PHP Version](https://img.shields.io/packagist/php-v/linkxtr/laravel-links.svg?style=flat-square)](https://packagist.org/packages/linkxtr/laravel-links)
[![Laravel Version](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20?style=flat-square&logo=laravel)](https://packagist.org/packages/linkxtr/laravel-links)
[![Tests](https://img.shields.io/github/actions/workflow/status/Linkxtr/laravel-links/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/Linkxtr/laravel-links/actions/workflows/tests.yml)
[![Code Coverage](https://img.shields.io/badge/coverage-100%25-brightgreen?style=flat-square)](https://github.com/Linkxtr/laravel-links)
[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-level%20max-blue?style=flat-square)](https://github.com/Linkxtr/laravel-links)
[![Plumb score](https://plumbphp.dev/badges/linkxtr/laravel-links/composite.svg)](https://plumbphp.dev/packages/linkxtr/laravel-links)
[![License](https://img.shields.io/packagist/l/linkxtr/laravel-links.svg?style=flat-square)](https://packagist.org/packages/linkxtr/laravel-links)

**`linkxtr/laravel-links`** turns any URL in your Laravel 12 or 13 application into a **trackable, campaign-aware, retargetable, privacy-safe short link** in under 2 minutes.

It is a **headless engine**—no rigid dashboard or opinionated UI is forced on you. You get cache-first slug resolution, lossless UTM merging, an XSS-hardened retargeting pixel bridge, GDPR-friendly click analytics, GeoIP/device detection, and cross-database funnel reporting ready to plug into any Laravel app, API, Blade/Livewire/Inertia stack, or Filament panel.

---

## Why Use This Instead of Building From Scratch?

Building a short-link table and a `redirect()->away()` controller takes ten minutes. Making it **fast, privacy-compliant, retargeting-capable, and bug-free in production** takes weeks of edge-case engineering.

| Production Challenge | Building From Scratch (DIY) | `linkxtr/laravel-links` Out of the Box |
| :--- | :--- | :--- |
| **1. Redirect Latency & Cache Invalidation** | Queries the database on every click, or leaves stale redirects cached after edits or exhausted click caps. | **Sub-5ms cache-first resolution** (`LaravelLinkCache` + `CachedLink` DTO) with automatic invalidation on `Link` / `LinkPixel` changes and `max_clicks` exhaustion. |
| **2. Retargeting on External URLs** | Impossible when sending traffic to App Store, WhatsApp, YouTube, Gumroad, or partner sites you don't own. | **XSS-hardened HTML Pixel Bridge** fires Meta, TikTok, GA4, Snapchat, or opt-in Custom pixels (`JSON_HEX_*` escaping + `delay_ms` + `<meta http-equiv="refresh">`) before forwarding. |
| **3. Privacy & GDPR Compliance** | Stores raw visitor IP addresses in `clicks` tables (creating PII liability) or loses unique-visitor counts altogether. | **Monthly rotating HMAC-SHA256 `ip_hash`** keyed by `privacy.ip_hash_salt` (or `app.key`) + `YYYY-MM`. Unique visitors work cleanly without ever storing raw IPs. |
| **4. GeoIP & Bot/Device Parsing** | Requires paid APIs or multi-hundred-MB User-Agent & GeoIP dependencies just to tell mobile traffic from crawlers. | **Zero-cost edge GeoIP** (`CloudflareGeoDetector` default, optional `MaxMindGeoDetector` `.mmdb`, `NullGeoDetector`) + in-memory `LightweightAgentDetector` with zero bloated UA databases. |
| **5. Write Contention on Click Spikes** | Runs GeoIP lookups, UA parsing, and `INSERT`/`UPDATE` queries synchronously inside the redirect request. | **Async queued click ingestion** via `ProcessLinkClickJob` (with configurable queue connection/name) and atomic `clicks_count` increments inside a DB transaction. |
| **6. UTM & Fragment Merging** | Naive `?utm_source=...` concatenation breaks URLs that already have query parameters or `#section` anchors. | **Lossless URL reconstruction** preserves existing query params, overwrites colliding UTM keys, ignores empty/null UTMs, and keeps `#fragments` intact. |
| **7. Cross-Database Funnel Reporting** | Hand-rolled `DATE()` / `GROUP BY` SQL breaks when moving between SQLite, MySQL, MariaDB, PostgreSQL, and SQL Server. | **Portable analytics engine** (`clicksPerDay()`, `countryByLinkMatrix()`, `campaignFunnelComparison()`) verified across SQLite, MySQL, MariaDB, PostgreSQL, and SQL Server. |
| **8. Multi-Tenancy & Ownership** | Retrofitting `tenant_id` scoping and polymorphic ownership later requires rewriting queries and cache keys. | **Optional tenancy & morphs built in**: configurable `tenancy.column`, `forTenant()` scopes, tenant-isolated cache keys, and polymorphic `owner()` relations. |
| **9. Reliability & Edge-Case Verification** | Unverified corner cases in expiry checks, password gates, slug collisions, and bot filtering. | **Battle-tested rigor**: PHPStan level `max`, `100%` type coverage, `100%` code coverage, and `100%` mutation score (**764 mutations tested**) — zero suppressions. |

---

## Real-World Use Cases

- **Offline Printed QR Codes vs. Digital Clicks**: Pair short links with [`linkxtr/laravel-qrcode`](https://github.com/Linkxtr/laravel-qrcode) and append `?src=qr` to printed packaging, flyers, or restaurant menus. Measure physical QR scans separately from social or email clicks inside the exact same campaign.
- **Retargeting Visitors on Third-Party Platforms**: Build Meta, TikTok, GA4, or Snapchat audiences for clicks headed to App Store listings, WhatsApp chats, YouTube videos, Gumroad checkouts, or affiliate offers where you cannot install tracking scripts.
- **Time-Boxed, Click-Capped & VIP Links**: Run flash promos with `expires_at`, distribute single-use or capped giveaways with `max_clicks`, and gate private assets behind bcrypt-hashed `password` challenges (`HTTP 403` session-unlocked flow).
- **Multi-Tenant SaaS Products**: Let workspaces, agencies, or creators manage their own links, campaigns, pixels, and analytics in complete isolation using `tenancy.column` and polymorphic `owner()` relations.

---

## How a Click Works

Every request to `/l/{slug}` follows the deterministic lifecycle defined in [`SPEC.md`](SPEC.md):

```mermaid
flowchart TD
    A["Request: GET /l/{slug}"] --> B["Cache Lookup (LinkCacheContract)"]
    B -->|Miss| C["Query Link + Active Pixels (DB)"]
    C -->|Not Found| D["HTTP 404"]
    B -->|Hit| E["Validate Status & expires_at"]
    C -->|Found & Cached| E
    E -->|Paused / Archived / Expired| F["HTTP 410"]
    E -->|Active| G["Validate max_clicks"]
    G -->|clicks_count >= max_clicks| F
    G -->|Within Limit| H{"Password Protected?"}
    H -->|Yes & No Session Auth| I["HTTP 403 Password Challenge (POST /l/{slug}/verify)"]
    I -->|Valid Password| A
    H -->|Unlocked or Public| J["Dispatch Async ProcessLinkClickJob (GeoIP, UA, Monthly HMAC ip_hash, ?src=qr, clicks_count++)"]
    J --> K{"Active Pixels Attached?"}
    K -->|Yes| L["HTTP 200 XSS-Safe HTML Pixel Bridge (delay_ms JS redirect + meta refresh fallback)"]
    K -->|No| M["HTTP 301 / 302 / 307 / 308 Redirect"]
    L --> N["Destination URL with Merged UTMs & #fragment"]
    M --> N
```

> **Note on `max_clicks`**: When a link defines `max_clicks`, `ProcessLinkClickJob` automatically invalidates the cached slug after persisting the click so limit exhaustion (`HTTP 410`) takes effect immediately.

---

## Installation

Install the package via Composer (requires **PHP 8.3+** and **Laravel 12 or 13**):

```bash
composer require linkxtr/laravel-links
```

Publish the configuration and database migration, then run the migrations:

```bash
php artisan vendor:publish --tag=laravel-links-config
php artisan vendor:publish --tag=laravel-links-migrations
php artisan migrate
```

Optionally publish the Blade views (`pixel-bridge.blade.php` and `password-challenge.blade.php`) to customize their HTML/styling:

```bash
php artisan vendor:publish --tag=laravel-links-views
```

*(You can also publish everything at once with `--tag=laravel-links`.)*

If you plan to use the local MaxMind GeoIP driver instead of edge proxy headers, install the suggested reader package:

```bash
composer require geoip2/geoip2
```

---

## Quickstart

### Creating, Updating & Resolving Short Links

Use the `Linkxtr\Links\Facades\Links` facade (backed by `LinkManager`):

```php
use Linkxtr\Links\Enums\LinkStatus;
use Linkxtr\Links\Enums\RedirectType;
use Linkxtr\Links\Facades\Links;

$link = Links::create([
    'slug' => 'spring-launch',
    'destination_url' => 'https://example.com/pricing?plan=pro#annual',
    'title' => 'Spring Launch Pricing',
    'redirect_type' => RedirectType::Permanent301,
    'status' => LinkStatus::Active,
]);

// Generate the full public URL (e.g. https://your-app.com/l/spring-launch)
$shortUrl = Links::shortUrl($link->slug);
```

### Expiration, Click Caps & Password Protection

Pass `'password'` in `$attributes` when calling `Links::create()` or `Links::update()`—`LinkManager` automatically hashes it into `password_hash` and unsets the plaintext key:

```php
use Linkxtr\Links\Enums\LinkStatus;
use Linkxtr\Links\Facades\Links;

$vipLink = Links::create([
    'slug' => 'vip-deck',
    'destination_url' => 'https://example.com/pitch-deck',
    'expires_at' => now()->addDays(7),
    'max_clicks' => 100,
    'password' => 'founder-preview-2026',
]);

// Pause or update a link (automatically flushes cached slug)
Links::update($vipLink, [
    'status' => LinkStatus::Paused,
]);

// Lookup & management helpers
$found = Links::findBySlug('vip-deck');
Links::delete($vipLink);
```

When a visitor hits a password-protected link (`GET /l/vip-deck`), `RedirectController` renders `laravel-links::password-challenge` with HTTP `403`, posts to `POST /l/vip-deck/verify` (`laravel-links.password.verify`), stores authorization in the session key `laravel_links_auth_{uuid}`, and redirects back to the short link.

---

## Campaigns, UTM Merging & QR Scan Attribution

Group links under a `LinkCampaign` and attach `utm_params` directly on each `Link`:

```php
use Linkxtr\Links\Facades\Links;
use Linkxtr\Links\Models\LinkCampaign;

$campaign = LinkCampaign::query()->create([
    'name' => 'Spring Product Launch',
    'slug' => 'spring-2026',
    'utm_source' => 'newsletter',
    'utm_medium' => 'email',
    'utm_campaign' => 'spring-launch',
    'is_active' => true,
    'starts_at' => now(),
    'ends_at' => now()->addMonth(),
]);

$link = Links::create([
    'campaign_id' => $campaign->id,
    'slug' => 'spring-offer',
    'destination_url' => 'https://example.com/checkout?plan=pro&utm_source=old#summary',
    'utm_params' => [
        'utm_source' => 'newsletter',
        'utm_medium' => 'email',
        'utm_campaign' => 'spring-launch',
        'utm_content' => null, // null or '' keys are ignored
    ],
]);
```

When resolved, `LinkRedirectionEngine` merges `utm_params` cleanly into the destination URL:
- Non-colliding query parameters (`plan=pro`) are **preserved**.
- Colliding keys (`utm_source=old`) are **overwritten** (`utm_source=newsletter`).
- Empty or `null` UTM entries (`utm_content`) are **dropped**.
- URL `#fragment` (`#summary`) is **preserved** at the end.

Result: `https://example.com/checkout?plan=pro&utm_source=newsletter&utm_medium=email&utm_campaign=spring-launch#summary`.

### QR Scan Attribution (`?src=qr`)

Any click containing the configured QR query parameter (default `?src=qr`) is flagged as `is_qr_scan = true` on `LinkClick`. Pair it directly with `linkxtr/laravel-qrcode`:

```php
use Linkxtr\Links\Facades\Links;
use Linkxtr\QrCode\Facades\QrCode;

$qrUrl = Links::shortUrl($link->slug).'?src=qr';

$svg = QrCode::size(300)
    ->errorCorrection('H')
    ->generate($qrUrl);
```

---

## Retargeting Pixels

Attach one or more `LinkPixel` records to any link. Supported `PixelProvider` cases:

- `PixelProvider::Meta` — Meta Pixel (`fbq` + `<noscript>` fallback)
- `PixelProvider::TikTok` — TikTok Pixel (`ttq`)
- `PixelProvider::Ga4` — Google Analytics 4 (`gtag`)
- `PixelProvider::Snapchat` — Snapchat Pixel (`snaptr`)
- `PixelProvider::Custom` — Custom inline HTML/JS (rendered **only** when `laravel-links.pixels.allow_custom_scripts` is `true`)

```php
use Linkxtr\Links\Enums\PixelProvider;
use Linkxtr\Links\Facades\Links;
use Linkxtr\Links\Models\LinkPixel;

$metaPixel = LinkPixel::query()->create([
    'name' => 'Primary Meta Pixel',
    'provider' => PixelProvider::Meta,
    'pixel_id' => '123456789012345',
    'is_active' => true,
]);

$ga4Pixel = LinkPixel::query()->create([
    'name' => 'Marketing GA4',
    'provider' => PixelProvider::Ga4,
    'pixel_id' => 'G-XXXXXXXXXX',
    'is_active' => true,
]);

$link = Links::create([
    'slug' => 'app-download',
    'destination_url' => 'https://apps.apple.com/app/id123456789',
], [$metaPixel->id, $ga4Pixel->id]);
```

When a link has active pixels, `RedirectController` returns HTTP `200` with `laravel-links::pixel-bridge`:
- Every `pixel_id` and `destinationUrl` embedded in `<script>` blocks is encoded with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`.
- URLs inside HTML attributes (`<meta http-equiv="refresh">`, `<a href>`, `<img src>`) are HTML-escaped.
- Visitors are redirected via `setTimeout` + `window.location.replace(...)` after `pixels.delay_ms` (default `250` ms), with a `<meta http-equiv="refresh">` and `<noscript>` link fallback.

---

## Funnel & Geo Analytics

Query portable, typed DTO collections via `Links::analytics()`:

```php
use Linkxtr\Links\Facades\Links;

$from = now()->subDays(30);
$to = now();

// 1. Daily time-series (Collection<int, DailyClicksPoint>)
$daily = Links::analytics()->clicksPerDay(
    linkId: $link->id,
    from: $from,
    to: $to,
);

// 2. Country-by-link matrix (Collection<int, CountryLinkMatrixRow>)
$matrix = Links::analytics()->countryByLinkMatrix(
    linkId: $link->id,
    from: $from,
    to: $to,
);

// 3. Campaign funnel comparison (Collection<int, CampaignFunnelSummary>)
$funnels = Links::analytics()->campaignFunnelComparison(
    from: $from,
    to: $to,
);
```

### Analytics DTO Reference

| Method | Return DTO | Exact Public Properties |
| :--- | :--- | :--- |
| `clicksPerDay(?int $linkId = null, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?string $tenantId = null)` | `DailyClicksPoint` | `string $date` (`YYYY-MM-DD`), `int $totalClicks`, `int $uniqueVisitors`, `int $qrScans` |
| `countryByLinkMatrix(?int $linkId = null, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?string $tenantId = null)` | `CountryLinkMatrixRow` | `string $countryCode` (`"UNKNOWN"` when null), `int $linkId`, `string $slug`, `int $totalClicks`, `int $uniqueVisitors` |
| `campaignFunnelComparison(?CarbonInterface $from = null, ?CarbonInterface $to = null, ?string $tenantId = null)` | `CampaignFunnelSummary` | `int $campaignId`, `string $campaignName`, `string $campaignSlug`, `int $totalLinks`, `int $totalClicks`, `int $uniqueVisitors`, `int $qrScans`, `int $humanClicks`, `int $botClicks` |

---

## Optional Multi-Tenancy & Polymorphic Ownership

Enable tenant scoping and owner morphs in `config/laravel-links.php` (or `.env`):

```dotenv
LARAVEL_LINKS_TENANCY_COLUMN=tenant_id
LARAVEL_LINKS_OWNER_ENABLED=true
```

All core models (`Link`, `LinkCampaign`, `LinkPixel`, `LinkClick`) include `HasTenantScope`, and `Link`, `LinkCampaign`, and `LinkPixel` include `HasOwnerRelation`:

```php
use Linkxtr\Links\Facades\Links;
use Linkxtr\Links\Models\Link;

// Create a tenant-scoped & owner-bound link
$link = Links::create([
    'tenant_id' => 'acme-corp',
    'owner_type' => $user->getMorphClass(),
    'owner_id' => (string) $user->getKey(),
    'slug' => 'pricing',
    'destination_url' => 'https://acme.example.com/pricing',
]);

// Resolve or query scoped to a tenant
$found = Links::findBySlug('pricing', tenantId: 'acme-corp');
$tenantLinks = Link::query()->forTenant('acme-corp')->active()->get();
$owner = $found?->owner;

// Tenant-scoped analytics
$daily = Links::analytics()->clicksPerDay(tenantId: 'acme-corp');
```

> **Custom Redirect Routing for Multi-Tenant Domains**: If you resolve tenants from a subdomain or custom middleware, set `routes_enabled` to `false` in `config/laravel-links.php` and call `Links::resolve($slug, $request, $tenantId)` inside your own controller.

---

## Extending GeoIP, Device Detection & Cache

All infrastructure boundaries are bound to clean contracts in `LinksServiceProvider`, so you can swap any implementation in your `AppServiceProvider`:

- **`Linkxtr\Links\Contracts\GeoDetectorContract`**
  - Built-in drivers (`geo.driver`): `'cloudflare'` (`CloudflareGeoDetector`, reads `CF-IPCountry` / `CloudFront-Viewer-Country` / `X-Country-Code` and `CF-IPCity` / `CloudFront-Viewer-City` / `X-City`), `'maxmind'` (`MaxMindGeoDetector`), `'null'` (`NullGeoDetector`).
  - Signature: `public function detect(array $headers, ?string $ipAddress = null): GeoLocation;` (`?string $countryCode`, `?string $city`).
- **`Linkxtr\Links\Contracts\DeviceDetectorContract`**
  - Default: `LightweightAgentDetector` returning `ClientDeviceProfile` (`DeviceType $deviceType`, `?string $os`, `?string $browser`, `bool $isRobot`).
  - Signature: `public function detect(string $userAgent): ClientDeviceProfile;`
- **`Linkxtr\Links\Contracts\LinkCacheContract`**
  - Default: `LaravelLinkCache` storing `CachedLink` DTOs.
  - Methods: `get(string $key): ?CachedLink`, `put(string $key, CachedLink $link): void`, `forget(string $key): void`.

```php
use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\Contracts\LinkCacheContract;

$this->app->singleton(GeoDetectorContract::class, CustomGeoDetector::class);
$this->app->singleton(LinkCacheContract::class, CustomLinkCache::class);
```

---

## Configuration Reference

Published to `config/laravel-links.php`:

| Key | Env Variable | Default | Description |
| :--- | :--- | :--- | :--- |
| `routes_enabled` | `LARAVEL_LINKS_ROUTES_ENABLED` | `true` | Auto-registers `GET /{prefix}/{slug}` (`laravel-links.redirect`) and `POST /{prefix}/{slug}/verify` (`laravel-links.password.verify`). |
| `prefix` | `LARAVEL_LINKS_PREFIX` | `'l'` | URL path prefix for public redirect routes. |
| `domain` | `LARAVEL_LINKS_DOMAIN` | `null` | Optional dedicated domain/subdomain for short links (e.g., `go.example.com`). |
| `middleware` | — | `['web']` | Middleware stack applied to public redirect routes. |
| `default_redirect_type` | — | `302` | Fallback HTTP status code (`301`, `302`, `307`, `308`) when none is set on a `Link`. |
| `tenancy.column` | `LARAVEL_LINKS_TENANCY_COLUMN` | `null` | Tenant identifier column name (falls back to `'tenant_id'` when scoped). |
| `tenancy.owner_enabled` | `LARAVEL_LINKS_OWNER_ENABLED` | `false` | Enables application-level polymorphic owner tracking workflows. |
| `geo.driver` | `LARAVEL_LINKS_GEO_DRIVER` | `'cloudflare'` | GeoIP driver: `'cloudflare'`, `'maxmind'`, or `'null'`. |
| `geo.maxmind_database_path` | `LARAVEL_LINKS_MAXMIND_DATABASE_PATH` | `null` | Filesystem path to a MaxMind `.mmdb` City database when using `'maxmind'`. |
| `pixels.delay_ms` | `LARAVEL_LINKS_PIXEL_DELAY_MS` | `250` | Interstitial delay in milliseconds before JS redirect on pixel-enabled links. |
| `pixels.allow_custom_scripts` | `LARAVEL_LINKS_ALLOW_CUSTOM_SCRIPTS` | `false` | Opt-in gate required to render `PixelProvider::Custom` scripts. |
| `cache.enabled` | `LARAVEL_LINKS_CACHE_ENABLED` | `true` | Enables cache-first slug resolution. |
| `cache.store` | `LARAVEL_LINKS_CACHE_STORE` | `null` | Specific Laravel cache store name (`null` uses default store). |
| `cache.prefix` | `LARAVEL_LINKS_CACHE_PREFIX` | `'laravel-links:slug:'` | Prefix prepended to cached slug keys. |
| `cache.ttl_seconds` | `LARAVEL_LINKS_CACHE_TTL` | `86400` | Cache entry lifetime in seconds. |
| `privacy.ip_hash_salt` | `LARAVEL_LINKS_IP_HASH_SALT` | `null` | Base HMAC salt for monthly rotating IP hashes (falls back to `app.key`). |
| `tracking.qr_query_param` | `LARAVEL_LINKS_QR_QUERY_PARAM` | `'src'` | Query parameter name checked for QR scan attribution. |
| `tracking.qr_query_value` | `LARAVEL_LINKS_QR_QUERY_VALUE` | `'qr'` | Query parameter value that marks a click as `is_qr_scan = true`. |
| `queue.connection` | `LARAVEL_LINKS_QUEUE_CONNECTION` | `null` | Queue connection for `ProcessLinkClickJob` (`null` uses app default). |
| `queue.name` | `LARAVEL_LINKS_QUEUE_NAME` | `null` | Queue name for `ProcessLinkClickJob` (`null` uses connection default). |
| `table_names` | — | `links`, `link_campaigns`, `link_pixels`, `link_pixel`, `link_clicks` | Customizable table names used by models, migrations, and analytics queries. |

---

## Quality & Testing

Run the full verification suite locally:

```bash
composer test              # Runs refactor, lint, types, type-coverage, and unit suites
composer test:lint         # Laravel Pint style check
composer test:refactor     # Rector dry-run check
composer test:types        # PHPStan level max analysis
composer test:type-coverage # Pest 100% type coverage check
composer test:unit         # Pest suite with 100% code coverage check
composer mutate            # Pest mutation testing (100% min mutation score)
```

---

## Linkxtr Multi-Runtime Ecosystem

`linkxtr/laravel-links` is part of the **Linkxtr** open-source ecosystem, sharing deterministic cross-language behavior via [`SPEC.md`](SPEC.md):

- **[`linkxtr/laravel-qrcode`](https://github.com/Linkxtr/laravel-qrcode)** — Modern QR code generator for Laravel 12 & 13 with decode-verified scannability
- **[`linkxtr/filament-qrcode`](https://github.com/Linkxtr/filament-qrcode)** — Filament form field, infolist entry, and action integration for QR codes
- **[`linkxtr/linkxtr-qrcode`](https://github.com/Linkxtr/linkxtr-qrcode)** — High-throughput Rust QR code runtime
- **[`linkxtr/laravel-qrcode-go`](https://github.com/Linkxtr/laravel-qrcode-go)** — Go QR code runtime following the shared Linkxtr spec
- **[`SPEC.md`](SPEC.md)** — Multi-runtime behavioral specification for `laravel-links`, `linkxtr-links` (Rust), and `laravel-links-go` (Go)
- **`linkxtr/filament-links`** *(upcoming)* — Full Filament admin resource, pixel manager, and analytics dashboard for `laravel-links`

---

## License

The MIT License (MIT). Please see [LICENSE](LICENSE) for more information.
