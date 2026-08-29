# Changelog

All notable changes to SD - Link Creator are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.1] - 2026-08-27

### Changed

* Shortcode rendering now always uses deferred link delivery (`href="#"`), requesting signed download links at click time via AJAX to keep pages 100% cacheable.
* Removed the `shortcode_link_mode` selector from the settings schema and admin interface while preserving backward-compatible defaults.
* Cleaned up admin dashboard quick-access bar to display a single unified documentation button.

### Fixed

* Pages rendering the `[sd_download]` shortcode are now fully cacheable by host/page cache plugins (LiteSpeed Cache, WP Rocket, Nginx FastCGI, Varnish) and CDNs; `DONOTCACHEPAGE` and `no-store` headers are strictly confined to the direct download endpoint and AJAX handlers.
* Replaced `<noscript>` markup with `<span class="sd-download-noscript">` and an `html.sd-js` CSS rule to prevent HTML minifiers and optimizers from breaking the no-JS fallback notice.
* Fixed date and time separator in dashboard logs table to prevent stray backslash characters under Persian/Jalali calendar plugins.
* Fixed deferred token lifecycle so maximum download caps and expiry windows are strictly enforced across repeated clicks.
* Fixed registration error feedback when site registration is disabled or email is already registered.
* Fixed toast notification close button styling to be circular and immune to WordPress theme overrides.
* Recorded and logged blocked and expired events in `wp_sd_logs` from public AJAX endpoints.

### Added

* Added flexible download rate limiting `{x} downloads in {y} hours` under Settings > General > Access and Token limits.
* Added "Clear User / IP Restrictions" tool under Settings > Tools to reset rate limits, login failures, and token quotas for any user or IP address.
* Added auto-detection and automatic country switching when users type international prefixes (`+98`, `+1`, etc.) into the registration mobile field.
* Added country flag and localized country names in the registration mobile country dropdown, with RTL/LTR responsive layout.
* Added data attributes (`data-cfasync="false"`, `data-no-optimize="1"`, `data-no-delay="1"`, `skip-lazy`) and integration filter hooks (LiteSpeed, WP Rocket, Autoptimize, SiteGround Optimizer, FlyingPress, Hummingbird) to exempt `secure-downloads-public.js` from JavaScript defer/delay optimizations.
* Added comprehensive automated security layers test suite (`tests/test-security-layers-comprehensive.php`).

## [1.0.0] - 2026-08-26

### Added

* Secure, token-based download links with a configurable expiry and HMAC signature.
* Per-file access policies: login requirement, IP lock, user binding, maximum download count, and hourly rate limiting.
* Local and remote (HTTPS) file delivery through storage provider profiles.
* A shortcode to render a download link or button inside WordPress content.
* An in-page login and registration popup for protected files, so visitors are never taken away from the page.
* Structured download event logs with status, provider, search and date-range filters, plus pagination and export.
* Bilingual Persian and English admin interface, with a Jalali date-range calendar for Persian locales and a Gregorian calendar for all other locales.
* Safe, bounded, opt-in data retention for expired tokens and stale logs.
* Compatibility with WordPress caching layers: cache-exclusion constants, no-store headers, and a deferred link mode.
* Documentation and administrative doc links that follow the site language.
