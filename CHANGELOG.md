# Changelog

All notable changes to `linkxtr/laravel-links` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.1] - 2026-12-17

### Fixed

- Scoped `link_campaigns.slug` uniqueness per tenant via composite unique index `uq_link_campaigns_tenant_slug` on `(tenant_id, slug)` so distinct tenants can share campaign slugs while preventing duplicate slugs within the same tenant.
- Enforced application-level uniqueness on `LinkCampaign` when `tenant_id` is `null` (single/unscoped tenant mode) so SQLite, MySQL, MariaDB, and PostgreSQL null-distinct unique index behavior cannot allow duplicate unscoped campaign slugs.

### Changed

- Updated `SPEC.md` (`1.1 link_campaigns`) to specify `Composite Unique (uq_link_campaigns_tenant_slug: tenant_id, slug)` and cross-dialect null-tenant uniqueness semantics.

## [1.0.0] - 2026-12-14

### Added

- Headless short link engine (`LinkRedirectionEngine`, `LinkManager`, `Links` facade) with cache-first slug resolution (`301`, `302`, `307`, `308`), expiration, max-click limits, and session-backed password challenges.
- Clean UTM parameter merging preserving existing destination query parameters and URL fragments.
- Cross-DB schema migration (`link_campaigns`, `links`, `link_pixels`, `link_pixel`, `link_clicks`) compatible with SQLite, MySQL, MariaDB, PostgreSQL, and SQL Server.
- Retargeting pixel support (`Meta`, `TikTok`, `Ga4`, `Snapchat`, and gated `Custom`) with `PixelScriptRenderer` XSS protection and `pixel-bridge.blade.php`.
- GeoIP detectors (`CloudflareGeoDetector`, `MaxMindGeoDetector`, `NullGeoDetector`, `GeoDetectorManager`) and `LightweightAgentDetector` for device/OS/browser/bot detection.
- Asynchronous `ProcessLinkClickJob` with monthly salted HMAC-SHA256 IP hashing, QR scan attribution (`?src=qr`), and atomic `clicks_count` increments.
- Portable `LinkAnalytics` queries (`clicksPerDay()`, `countryByLinkMatrix()`, `campaignFunnelComparison()`).
- Optional multi-tenancy scoping (`tenancy.column`) and polymorphic owner relations.
- Shared multi-runtime behavioral specification in `SPEC.md`.
