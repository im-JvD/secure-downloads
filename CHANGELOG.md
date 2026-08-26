# Changelog

All notable changes to SD - Link Creator are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
