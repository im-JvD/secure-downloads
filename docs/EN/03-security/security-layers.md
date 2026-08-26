<div dir="ltr">

# Security Layers

[نسخه فارسی](../../FA/03-security/security-layers.md)

SD - Link Creator applies multiple security layers to reduce the risk of direct access, uncontrolled link sharing, and downloads outside the site's policy. This document explains the layers at product level and intentionally avoids unnecessary internal details.

## Internal Download Route

Users do not receive direct access to the file path. Download requests go through the plugin route and the file is delivered only after validation succeeds.

## HMAC Signature

Download links are protected with an HMAC signature. This helps detect manual changes to sensitive link parameters.

## Link Expiration

Links can have a defined validity window. After expiration, download requests are rejected.

## One-Time Token Consumption

A token can be consumed once. This reduces the risk of reused or widely shared links.

## User Binding

When enabled, a token is bound to a WordPress user and cannot be used by another user.

## IP Binding

When enabled, a token is bound to the request IP. This option should be configured according to the site's audience and proxy environment.

## Login Requirement

Administrators can require users to be logged in before downloads are allowed. Guest visitors sign in or register through a secure in-page popup without leaving the page. Registration is protected by a nonce and per-IP rate limiting; the mobile number is received together with a country code, fully sanitized and normalized to E.164 (Persian/Arabic digits supported), and stored only in standardized form in user metadata (`sd_mobile` and `sd_mobile_country`). No browser-supplied data such as user roles is ever accepted.

## Rate Limiting

Download requests can be rate-limited to reduce abnormal or excessive usage.

## Maximum Download Count

A maximum download count can be applied according to the configured policy. In related settings, zero can represent an unlimited value depending on the setting semantics.

## File Status Validation

A file must exist, be active, and contain the required provider metadata before it can be delivered.

## Remote Download Gateway

Remote delivery is protected by an independent gate. Even when a file and profile exist, runtime remote downloads are not allowed unless Activate Gateway is enabled.

## Remote Provider Protection

The Download Host Provider accepts only valid and safe endpoints. Production endpoints must use HTTPS. The object key is validated as a relative identifier and must not be a full URL.

## SSRF Protection

For remote connections, the plugin validates host and IP information to avoid connections to internal or unauthorized destinations. This protection is applied inside the provider layer.

## Redirect Policy

The remote provider does not follow unexpected redirects. This reduces the risk of destination changes during remote delivery.

## Secret Reference Handling

The plugin does not render actual secret values in admin forms. `secret_reference` is stored and managed as a reference, and its value is not exposed in HTML or AJAX responses.

## Download Headers

The file delivery response is sent with `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private` and `Pragma: no-cache`, so neither the browser nor a shared proxy retains it. `X-Content-Type-Options: nosniff` prevents content-type sniffing, `Content-Disposition` carries the sanitized file name (no CRLF or quote injection is possible), and non-Latin names additionally get the standard `filename*=UTF-8''` parameter. Range support is advertised according to the provider's real capability.

## Cache Protection for Personalized Links

A download link is a personal, single-use credential. If any layer caches the page or response carrying it, the first visitor's link is shown to everyone else and the token model is broken. The plugin covers this risk at several layers: it defines the standard cache-exclusion constants (`DONOTCACHEPAGE` and friends) read by WordPress caching plugins, fires the dedicated LiteSpeed action, and explicitly writes no-store headers on the shortcode output, the download response, the denial page and the public AJAX responses. CDN bypass rules are documented in the [production checklist](production-checklist.md).

In addition, the link delivery mode is configurable: the default embeds the link in the HTML (working without JavaScript), while the deferred mode writes no token into the HTML at all, so a cached copy of the page holds no credential. Both modes are fail-safe: the worst case is a missing link, never another visitor's link.

## Production Guard for Test Mode

Local test mode bypasses every download security layer and exists only for development. When WordPress reports the site environment as `production`, the mode is neutralized automatically — even if the setting or its filter switched it on — and unlocking it requires an explicit constant in `wp-config.php`.

## Safe Data Retention

Used or expired tokens and old log entries are removed according to a configurable retention policy. Cleanup is age-based (a valid token is never deleted), runs in bounded batches so large tables are not disrupted, and is disabled by default so no data is removed without an administrator's decision.

## Security Logging

Successful and failed download events are logged so administrators can review access status and errors.

</div>
