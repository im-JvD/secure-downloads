=== SD - Link Creator ===
Contributors: im-JvD
Tags: downloads, download manager, secure downloads, file management, digital products
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create secure, controlled and auditable download links for your WordPress content.

== Description ==

SD - Link Creator lets a site administrator publish download files without ever exposing the physical file path. Every download request travels through the plugin's secure internal endpoint, is validated against a signed token with a configurable expiry, and is then delivered by a local or remote provider.

**Key features**

* Secure download links with signed HMAC tokens and configurable expiry.
* Per-file access policies: login requirement, IP lock, user binding, maximum download count, and hourly rate limiting.
* Local and remote file management through storage provider profiles.
* A shortcode to render a download link or button inside WordPress content.
* Structured event logs with status, provider, search and date-range filters in the admin dashboard, plus export from the Tools tab.
* An in-page login/registration popup for protected files, so visitors never leave the page.
* Bilingual Persian and English admin interface, with a Jalali date-range calendar for Persian locales and a Gregorian calendar for all other locales.
* Safe, bounded data retention for expired tokens and stale logs, off by default.

**Security posture**

Download links are personal, single-use credentials. The plugin keeps them out of every caching layer by defining the standard WordPress cache-exclusion constants, notifying LiteSpeed, and sending explicit no-store headers. The remote provider path is fail-closed and only runs when the gateway is enabled, and it enforces HTTPS-only endpoints, a bounded timeout, and SSRF protection.

== Installation ==

1. Upload the plugin folder to the WordPress plugins directory, or install it from the Plugins screen.
2. Activate the plugin.
3. Open the plugin settings from the "SD - LC" admin menu and configure the general settings.
4. Register your file and its access policies, and place the download shortcode in your content.

== Frequently Asked Questions ==

= Do users ever see the real file path? =

No. Downloads are delivered through the plugin's secure internal endpoint and validated against a signed token; the physical file address is never exposed.

= Can downloads be restricted to logged-in users? =

Yes. Enable "Require login" in the access policy and the plugin shows an in-page login/registration popup when a visitor clicks the link.

= Does the plugin support remote files? =

Yes. Using the Download Host Provider, files are delivered from a secure HTTPS endpoint. The remote path runs only when the "Remote gateway" option is enabled.

= How long are download links valid? =

Validity depends on the "Link expiry" setting. After expiry, usage, or a policy violation, the request is rejected.

= Can I limit how many times a file is downloaded? =

Yes. "Maximum downloads" and "Hourly rate limit" are configurable and apply to each link or policy.

= Is the plugin compatible with caching plugins? =

Yes. All pages containing the [sd_download] shortcode are fully cacheable by default. Download links are requested on click via an uncacheable AJAX endpoint, so cached HTML never contains personal tokens or credentials. Only the download endpoint and AJAX responses carry no-store cache-busting headers.

== Changelog ==

= 1.0.1 =

* Fix: Full page cacheability for all pages containing the [sd_download] shortcode.
* Fix: Replace <noscript> with CSS-based .sd-js state class on <html> to prevent HTML optimizer breakage.
* Fix: Clean date formatting in dashboard logs table without backslash escape issues in Persian/Jalali calendars.
* Fix: Strict quota and expiry enforcement for deferred link delivery across repeated clicks.
* Fix: Clear error messaging in registration modal when user registration is disabled or email exists.
* Fix: Circular close button on notification toasts immune to WordPress theme style overrides.
* Feature: Added flexible download rate limit {x} downloads in {y} hours.
* Feature: Added "Clear User / IP Restrictions" tool under Settings > Tools.
* Feature: Auto-detect and switch country code when entering international phone numbers in registration form.
* Feature: Automatically exempt public download script from delay/defer JavaScript optimizations across popular caching plugins.
* Change: Remove shortcode_link_mode switch from settings UI in favor of unified deferred link fetching on click.

= 1.0.0 =

* Initial public release.
* Secure, token-based download links with configurable expiry.
* Per-file access policies (login, IP lock, user binding, download limit, hourly rate limit).
* Local and remote (HTTPS) file delivery via storage provider profiles.
* Bilingual Persian/English admin interface with Jalali and Gregorian calendars.
* Structured download event logs with filters, search, pagination and export.
* Safe, bounded and opt-in data retention for expired tokens and stale logs.
* In-page login and registration for protected downloads.
* Compatibility with WordPress caching layers (cache-exclusion constants, no-store headers, deferred link mode).
