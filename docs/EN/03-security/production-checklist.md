<div dir="ltr">

# Production Checklist

[نسخه فارسی](../../FA/03-security/production-checklist.md)

Before using SD - Link Creator on a live website, review the following items.

This checklist has two kinds of entries:

- **Guaranteed by the plugin:** the plugin guarantees the behavior itself, so no manual action is required; it is listed for the administrator's awareness.
- **Administrator action:** the site administrator must review or configure it.

## General Settings

| Item | Type |
|---|---|
| Link expiration matches the site's requirements. | Administrator action |
| Login requirement is enabled for private content. | Administrator action |
| User binding and IP binding are configured according to the audience. | Administrator action |
| Rate limiting is enabled to reduce abnormal usage. | Administrator action |
| Local test mode has no effect in production. | Guaranteed by the plugin |

About local test mode: when WordPress reports the site environment as `production` (`wp_get_environment_type()`), local test mode is neutralized automatically, even if the setting is switched on or the `sd_local_test_mode` filter turns it on. Every download security layer stays active and the settings screen shows a warning. The only way to unlock it is an explicit constant in `wp-config.php`, which is a deliberate deployment-level action:

```php
define( 'SD_ALLOW_LOCAL_TEST_MODE', true );
```

## Caching and CDN

A generated download link is a personal, single-use credential. If any caching layer stores a page or a response that carries such a link, the first visitor's link is served to everybody else.

| Item | Type |
|---|---|
| Pages containing the `[sd_download]` shortcode are excluded from WordPress page caches. | Guaranteed by the plugin |
| The download endpoint and the public AJAX responses are never cached. | Guaranteed by the plugin |
| CDN bypass rules are defined for the download paths. | Administrator action |

What the plugin does automatically:

- Defines the standard cache-exclusion constants (`DONOTCACHEPAGE`, `DONOTCACHEOBJECT`, `DONOTCACHEDB`) read by WP Super Cache, W3 Total Cache, WP Rocket and similar plugins.
- Fires the dedicated LiteSpeed Cache action (`litespeed_control_set_nocache`), which does not read the constant above.
- Sends an explicit `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private` header together with `Pragma: no-cache` on the shortcode output, the file delivery response, the denial page and every public AJAX response. These headers are written independently of the WordPress version.
- Exposes the `sd_mark_response_uncacheable` action so other caching layers can be integrated.

What you must configure at the CDN:

- Never cache requests carrying the `sd_download` query parameter.
- Never cache `admin-ajax.php` (the `sd_prepare_download`, `sd_issue_download_link`, login and registration actions).
- Exclude pages containing the download shortcode from the edge cache, or switch to the deferred link mode.
- On Cloudflare, a Cache Rule matching "URI Query contains `sd_download`" with the Bypass Cache action is usually enough; add a path-based rule for the pages carrying the shortcode. Note that a `Cache-Control: no-store` header alone is ignored by some CDN configurations, so explicit rules are required.

If your platform cannot express these exclusions, switch the link mode described below to the deferred mode.

## Shortcode Link Mode

The "Download link delivery method" switch under Settings → General → Button and Link controls how the personalized link reaches the visitor (the `shortcode_link_mode` key):

- `inline` (default): the signed link is embedded in the page HTML. It works without JavaScript, and its confidentiality relies on the cache exclusions above.
- `deferred`: no token is placed in the HTML; the link is fetched from the uncacheable endpoint on click. Even if every cache-exclusion signal were ignored, a cached copy of the page contains no credential at all. Without JavaScript no link is displayed and an explanatory notice is shown instead (worst case: a missing link, never another visitor's link).

The deferred mode is recommended on sites with aggressive caching or a CDN that cannot express exclusions.

## Files

- Local files are stored outside directly public paths where appropriate.
- Inactive files are reviewed.
- Remote-file metadata is complete.

## Providers

| Item | Type |
|---|---|
| Remote endpoints use HTTPS. | Guaranteed by the plugin |
| Unused profiles are disabled or deleted. | Administrator action |
| `secret_reference` is not displayed in forms. | Guaranteed by the plugin |
| The remote gateway is enabled only when needed. | Guaranteed by the plugin (default off) |

The remote download gateway is fail-closed: until the "enable gateway" option is switched on, the remote path is blocked at three layers — during shortcode rendering (no link is produced), in the public link-issuing endpoint, and in the download handler itself. A missing or malformed option value is interpreted as "off".

## Logs and Data Retention

| Item | Type |
|---|---|
| Error logs are reviewed periodically. | Administrator action |
| The retention policy matches the site's requirements. | Administrator action |
| Old data is cleaned without disrupting large tables. | Guaranteed by the plugin |

The retention policy is configured under Settings → Tools → Data retention policy (its own sub-section, listed directly below Database optimization):

- **Daily automatic cleanup:** off by default. Nothing is deleted automatically until the administrator opts in.
- **Token retention age:** 30 days by default. A token is only removed when it is already used or expired AND older than the configured age; a valid, redeemable token is never deleted.
- **Log retention age:** 90 days by default.
- A value of zero for either window means "do not clean up automatically".

Deletion always runs in bounded batches (at most 500 rows per statement and at most 40 batches per table per run), so large tables never experience a long write lock and an existing backlog is drained across several runs. The "Run cleanup" button performs the same operation manually, and the result of the last run is displayed in the same panel.

The daily schedule is registered on activation and removed on deactivation or uninstall.

## Download Headers

- The file delivery response is sent with `no-store`, `private` and `Pragma: no-cache`.
- `X-Content-Type-Options: nosniff` is sent to prevent content-type sniffing.
- `Content-Disposition` carries the sanitized file name, plus the standard `filename*=UTF-8''` parameter for non-Latin (for example Persian) names.
- Range support is advertised according to the provider's real capability.

## Release

- Plugin version and release package version match.
- Development files and temporary artifacts are not included in the final package.
- Persian and English documentation are published with the release.

</div>
