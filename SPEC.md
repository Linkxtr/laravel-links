# Linkxtr Links — Multi-Runtime Behavioral Specification (`v1.0.0`)

This specification defines the exact database schema, redirect resolution lifecycle, URL/UTM merging rules, retargeting pixel bridge semantics, GeoIP/User-Agent detection, privacy-preserving IP hashing, and analytics aggregation contracts shared across:

- **`linkxtr/laravel-links`** (PHP / Laravel)
- **`linkxtr/linkxtr-links`** (Rust)
- **`linkxtr/laravel-links-go`** (Go)

All implementations MUST produce identical behavioral outputs and preserve schema compatibility across **SQLite, MySQL, MariaDB, PostgreSQL, and SQL Server**.

---

## 1. Database Schema Specification

Table names are configurable via `table_names` (defaults below). No dialect-specific `ENUM` column types or raw dialect-dependent expressions are used.

### 1.1 `link_campaigns`
| Column | Type | Nullable | Default | Index / Constraint |
| :--- | :--- | :--- | :--- | :--- |
| `id` | BigInt unsigned PK (auto-increment) | No | — | Primary Key |
| `uuid` | UUID / Char(36) | No | — | Unique |
| `tenant_id` | String(64) | Yes | `null` | Indexed |
| `owner_type` | String(255) | Yes | `null` | Composite Index (`idx_link_campaigns_owner`) |
| `owner_id` | String(64) | Yes | `null` | Composite Index (`idx_link_campaigns_owner`) |
| `name` | String(150) | No | — | — |
| `slug` | String(100) | No | — | Composite Unique (uq_link_campaigns_tenant_slug: tenant_id, slug) |
| `description` | Text | Yes | `null` | — |
| `utm_source` | String(100) | Yes | `null` | — |
| `utm_medium` | String(100) | Yes | `null` | — |
| `utm_campaign` | String(100) | Yes | `null` | — |
| `is_active` | Boolean | No | `true` | Indexed |
| `starts_at` | Timestamp | Yes | `null` | — |
| `ends_at` | Timestamp | Yes | `null` | — |
| `created_at` / `updated_at` / `deleted_at` | Timestamp | Yes | `null` | Soft Deletes |

> **Null-Tenant Uniqueness**: Because SQLite, MySQL, MariaDB, and PostgreSQL treat `NULL` values as distinct in composite unique indexes, implementations MUST enforce `(tenant_id IS NULL, slug)` uniqueness at the application layer so unscoped campaigns cannot duplicate slugs across dialects.

### 1.2 `links`
| Column | Type | Nullable | Default | Index / Constraint |
| :--- | :--- | :--- | :--- | :--- |
| `id` | BigInt unsigned PK | No | — | Primary Key |
| `uuid` | UUID / Char(36) | No | — | Unique |
| `tenant_id` | String(64) | Yes | `null` | Indexed |
| `owner_type` | String(255) | Yes | `null` | Composite Index (`idx_links_owner`) |
| `owner_id` | String(64) | Yes | `null` | Composite Index (`idx_links_owner`) |
| `campaign_id` | BigInt unsigned FK | Yes | `null` | FK → `link_campaigns.id` (`ON DELETE SET NULL`) |
| `slug` | String(64) | No | — | Unique (`utf8mb4_bin` collation on MySQL/MariaDB for case-sensitive slugs) |
| `destination_url` | Text | No | — | — |
| `title` | String(255) | Yes | `null` | — |
| `utm_params` | JSON | Yes | `null` | Map of `string -> ?string` |
| `status` | String(20) | No | `'active'` | Indexed (`active`, `paused`, `archived`) |
| `redirect_type` | SmallInt unsigned | No | `302` | Supported: `301`, `302`, `307`, `308` |
| `expires_at` | Timestamp | Yes | `null` | Indexed; Composite (`idx_links_status_expires`) |
| `max_clicks` | Int unsigned | Yes | `null` | — |
| `clicks_count` | BigInt unsigned | No | `0` | Atomically incremented on each click |
| `password_hash` | String(255) | Yes | `null` | Bcrypt / Argon2id compatible hash |
| `qr_options` | JSON | Yes | `null` | Optional QR metadata |
| `created_by` | BigInt unsigned | Yes | `null` | Indexed |
| `created_at` / `updated_at` / `deleted_at` | Timestamp | Yes | `null` | Soft Deletes |

### 1.3 `link_pixels`
| Column | Type | Nullable | Default | Index / Constraint |
| :--- | :--- | :--- | :--- | :--- |
| `id` | BigInt unsigned PK | No | — | Primary Key |
| `uuid` | UUID / Char(36) | No | — | Unique |
| `tenant_id` | String(64) | Yes | `null` | Indexed |
| `owner_type` / `owner_id` | String(255) / String(64) | Yes | `null` | Composite Index (`idx_link_pixels_owner`) |
| `name` | String(150) | No | — | — |
| `provider` | String(32) | No | — | Indexed (`meta`, `tiktok`, `ga4`, `snapchat`, `custom`) |
| `pixel_id` | String(120) | No | — | — |
| `custom_script` | Text | Yes | `null` | Rendered only if `allow_custom_scripts = true` |
| `is_active` | Boolean | No | `true` | Indexed |
| `created_at` / `updated_at` / `deleted_at` | Timestamp | Yes | `null` | Soft Deletes |

### 1.4 `link_pixel` (Pivot)
- `id`, `link_id` (FK → `links.id` `CASCADE`), `link_pixel_id` (FK → `link_pixels.id` `CASCADE`), `created_at`, `updated_at`.
- Unique index `uq_link_pixel` on `(link_id, link_pixel_id)`.

### 1.5 `link_clicks`
- `id`, `link_id` (FK → `links.id` `CASCADE`), `campaign_id` (nullable FK → `link_campaigns.id`, `SET NULL` or `NO ACTION` on SQL Server), `tenant_id` (nullable String(64), indexed).
- `ip_hash` (`Char(64)`), `country_code` (`Char(2)` nullable), `city` (`String(100)` nullable).
- `device_type` (`String(20)` default `'other'`: `desktop`, `mobile`, `tablet`, `bot`, `other`), `os` (`String(50)` nullable), `browser` (`String(50)` nullable).
- `referrer_domain` (`String(255)` nullable), `referrer_url` (`Text` nullable).
- `is_robot` (`Boolean` default `false`), `is_qr_scan` (`Boolean` default `false`).
- `created_at` (`Timestamp` indexed).
- Composite Analytics Indexes:
  - `idx_clicks_link_time` (`link_id`, `created_at`)
  - `idx_clicks_campaign_time` (`campaign_id`, `created_at`)
  - `idx_clicks_link_country` (`link_id`, `country_code`)
  - `idx_clicks_link_device` (`link_id`, `device_type`)
  - `idx_clicks_link_referrer` (`link_id`, `referrer_domain`)

---

## 2. Redirect Resolution Lifecycle

1. **Route**: `GET /{prefix}/{slug}` (default prefix `l`, slug regex `[a-zA-Z0-9_\-]+`).
2. **Cache Lookup**:
   - Key: `{cache_prefix}{slug}` (or `{cache_prefix}{tenant_id}:{slug}` when tenant-scoped).
   - Cache miss queries `links` where `deleted_at IS NULL` and loads attached active `link_pixels` (`is_active = true`).
   - Missing link → **HTTP `404`**.
3. **Validation Order**:
   1. **Status & Expiry**: If `status !== 'active'` OR (`expires_at !== null` AND `expires_at <= now()`) → **HTTP `410`**.
   2. **Max Clicks**: If `max_clicks !== null` AND `clicks_count >= max_clicks` → **HTTP `410`**.
   3. **Password Gate**: If `password_hash` is non-empty and session key `laravel_links_auth_{uuid}` is not `true` → **HTTP `403`** rendering password challenge form (`POST /{prefix}/{slug}/verify`).
      - Valid password stores `true` in session key and redirects (`302`) to `GET /{prefix}/{slug}`.
      - Invalid/empty password returns **HTTP `403`** with error message.
4. **Click Attribution & Async Job**:
   - Compute `ip_hash`, capture headers, user agent, referrer, `is_qr_scan`, and timestamp.
   - Dispatch click ingestion asynchronously (never write raw client IP to `link_clicks`).
   - If `max_clicks` is non-null, invalidate cached slug entry after click persistence so limit exhaustion is immediately reflected.
5. **Response**:
   - If at least one active pixel renders non-empty HTML: return **HTTP `200`** HTML Pixel Bridge.
   - Otherwise: return HTTP redirect (`301`, `302`, `307`, or `308`) with `Location` set to the merged destination URL.

---

## 3. UTM Parameter Merging Rules

Given `destination_url` and `utm_params` (`?array<string, ?string>`):
1. Filter out keys in `utm_params` whose value is `null` or `''` (empty string).
2. If no non-empty UTM parameters remain, return `destination_url` unchanged.
3. Parse `destination_url` into `(scheme, host, port, path, query, fragment)`.
4. Parse existing `query` string into key-value map `existing`.
5. Merge: `merged = array_merge(existing, filtered_utm)`:
   - All non-colliding existing destination query parameters are preserved.
   - Keys present in `utm_params` overwrite colliding keys.
6. Reconstruct URL preserving `scheme`, `host`, `port`, `path`, `?` + RFC-3986/form-encoded `merged` query string, and `#fragment` (if present).

---

## 4. Pixel Bridge & XSS Safety

Supported providers (`PixelProvider`):
- `meta`: Meta Pixel (`fbq('init', <id>); fbq('track', 'PageView');`) + `<noscript>` `<img>` fallback.
- `tiktok`: TikTok Pixel (`ttq.load(<id>); ttq.page();`).
- `ga4`: Google Analytics 4 (`gtag/js?id=<url_encoded_id>` + `gtag('config', <id>);`).
- `snapchat`: Snapchat Pixel (`snaptr('init', <id>); snaptr('track', 'PAGE_VIEW');`).
- `custom`: Rendered **only** when `pixels.allow_custom_scripts` is `true` and `custom_script` is non-empty after trimming.

**XSS Hardening**:
- Every `pixel_id` and `destinationUrl` embedded inside inline `<script>` blocks MUST be JSON-encoded with hex escaping for `<`, `>`, `&`, `'`, and `"` (`JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`).
- Every URL/attribute interpolation in HTML (`<meta http-equiv="refresh">`, `<a href>`, `<img src>`) MUST be HTML-escaped (`htmlspecialchars(..., ENT_QUOTES)`).
- Delay behavior:
  - JS redirect: `setTimeout(function () { window.location.replace(destination); }, delay_ms);` (default `250` ms).
  - Fallback: `<meta http-equiv="refresh" content="{max(1, ceil(delay_ms / 1000))};url={escaped_destination}">`.

---

## 5. GeoIP & User-Agent Resolution

### 5.1 GeoIP Drivers (`cloudflare` | `maxmind` | `null`)
- **Cloudflare (`cloudflare`, default)**:
  - Case-insensitive header precedence for country: `CF-IPCountry` → `CloudFront-Viewer-Country` → `X-Country-Code`. Accepted only if matching `^[A-Za-z]{2}$`, normalized to uppercase.
  - Case-insensitive header precedence for city: `CF-IPCity` → `CloudFront-Viewer-City` → `X-City`. Trimmed and truncated to `100` characters.
- **MaxMind (`maxmind`)**:
  - Reads `.mmdb` city database using transient client IP. Gracefully returns `(null, null)` if IP, database file, or reader library is unavailable or lookup fails.
- **Null (`null`)**: Always returns `(null, null)`.

### 5.2 User-Agent Parser (`LightweightAgentDetector`)
1. Empty UA → `(other, null, null, is_robot: false)`.
2. Bot regex (case-insensitive): `(bot|crawler|spider|slurp|facebookexternalhit|twitterbot|slackbot|whatsapp|telegrambot|curl|wget|python|guzzle)` → `(bot, null, null, is_robot: true)`.
3. Device type precedence:
   - `tablet`: `(ipad|tablet|(android(?!.*mobile))|(windows(?!.*phone)(.*touch))|kindle|playbook|silk)`
   - `mobile`: `(mobile|iphone|ipod|android.*mobile|blackberry|bb10|windows phone|opera mini|iemobile)`
   - `desktop`: fallback for non-bot, non-empty UAs.
4. OS precedence: `Windows 10/11` → `Windows` → `iOS` → `Android` → `macOS` → `ChromeOS` → `Linux` → `null`.
5. Browser precedence: `Edge` (`edg`) → `Opera` (`opr|opera`) → `Chrome` (`chrome|crios`) → `Firefox` (`firefox|fxios`) → `Safari` (`safari`) → `null`.

---

## 6. Salted Privacy-First IP Hashing & QR Attribution

- **Salted IP Hash**:
  - `base_salt = privacy.ip_hash_salt ?: app.key ?: 'laravel-links-default-salt'`
  - `monthly_salt = base_salt + '-' + YYYY-MM` (UTC/app date)
  - `ip_hash = HMAC-SHA256(key = monthly_salt, message = client_ip)` lowercase 64-char hex.
- **Referrer Domain**: Lowercased host parsed from `Referer` header (`null` if missing or hostless).
- **QR Scan Detection**: `is_qr_scan = (query[tracking.qr_query_param] === tracking.qr_query_value)` (default `?src=qr`).

---

## 7. Analytics Aggregation Shapes

1. **`DailyClicksPoint`** (`clicksPerDay(linkId?, from?, to?, tenantId?)`):
   - `{ date: "YYYY-MM-DD", totalClicks: int, uniqueVisitors: int, qrScans: int }` sorted ascending by `date`.
2. **`CountryLinkMatrixRow`** (`countryByLinkMatrix(linkId?, from?, to?, tenantId?)`):
   - `{ countryCode: string ("UNKNOWN" when null), linkId: int, slug: string, totalClicks: int, uniqueVisitors: int }` sorted by `totalClicks DESC`, `linkId ASC`, `countryCode ASC`.
3. **`CampaignFunnelSummary`** (`campaignFunnelComparison(from?, to?, tenantId?)`):
   - `{ campaignId: int, campaignName: string, campaignSlug: string, totalLinks: int, totalClicks: int, uniqueVisitors: int, qrScans: int, humanClicks: int, botClicks: int }` sorted by `totalClicks DESC`.
