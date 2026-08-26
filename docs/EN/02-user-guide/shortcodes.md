<div dir="ltr">

# Shortcodes

[نسخه فارسی](../../FA/02-user-guide/shortcodes.md)

The plugin uses shortcodes to display download links or buttons in WordPress content. Administrators can place registered files inside posts, pages, or any shortcode-compatible area.

## General Use

A shortcode references a file record and renders a clickable output. The output style is controlled by the global settings and file-level overrides.

## Security Behavior

Displaying a shortcode does not expose direct file access. When clicked, the request goes through the plugin's secure route, where tokens, access policies, and file status are validated.

## Download Experience

Before a download starts, the link is pre-validated through a read-only check (the token is not consumed). If the link is denied for any reason — expiry, prior use, IP or user mismatch, download cap, or an inactive file — a timed red notification appears on the same page with a Persian or English message (based on the site language), and the visitor never leaves the page. On success, the download starts on the same page without any navigation and a success notification is shown. In browsers without JavaScript, the previous behavior is preserved: the localized error message renders on the standard WordPress page.

## Login-Required Downloads and Visitor Registration

If a file requires login, clicking the link opens a login/register popup (styled like the plugin settings pages, with green action buttons) instead of navigating away. The register form collects full name, email, mobile number, and password.

- **International mobile field:** a country dial-code selector sits next to the number input showing **flag + dial code** per option (e.g. the Iranian flag with +98) and is pre-selected from the visitor IP (trusted Cloudflare header, or the `sd_visitor_country_code` filter for services like MaxMind; otherwise the country matching the site language is used). The selector covers every country, and the number example — with no thousands separators — updates as the country changes.
- **Number storage:** the number is normalized to E.164 (e.g. `+989123456789`) together with the ISO country code.
- **Two-sided validation:** client and server errors are shown in the site language (Persian and Arabic digits are accepted and converted to Latin digits). Registration is protected by rate limiting and a nonce.

After a successful login or registration, the download starts on the same page and a timed success notification is shown.

## Link Delivery and Caching

A download link is a personal, single-use credential, so the page rendering the shortcode must never be stored by a caching layer. The plugin automatically defines the standard cache-exclusion constants, signals LiteSpeed, and sends `no-store` headers. CDN bypass rules must be configured by the administrator; see the [production checklist](../03-security/production-checklist.md).

The "Download link delivery method" switch under Settings → General → Button and Link decides how the link reaches the visitor. A short description of the selected mode is shown directly beneath the switch.

### Inline mode (default)

While the page renders, the plugin mints a secure token, stores it, and embeds the complete link in the `href` attribute. Clicking follows that link directly.

- **Benefit:** works without JavaScript; the link is ready for every visitor as soon as the page loads.
- **Risk:** the link lives in the HTML. If any layer caches the page, the same link is served to later visitors. That is why the plugin marks the page with the cache-exclusion constants and the `no-store` header — but those signals must be honoured by your stack.
- **Expiry note:** the link's lifetime starts when the **page is rendered**. With a short expiry (say one minute), a visitor who clicks later finds the link already expired.
- **Best for:** sites without page caching, or sites where the cache and CDN exclusion rules are correctly configured.

### Fetch on click mode

No token is created and no link is written into the HTML while the page renders. When the visitor clicks, the browser calls the uncacheable `sd_issue_download_link` route, the token is minted at that moment for that visitor, and the download starts.

- **Benefit:** even if every cache-exclusion signal is ignored, a cached copy of the page contains no abusable link, because no link was ever in the HTML.
- **Side benefit:** the expiry countdown starts at the **click**, so a short expiry is no longer a problem.
- **Side benefit:** visits that never click the button (including bots) create no token rows at all.
- **Limitation:** requires JavaScript. Browsers without it see an explanatory notice instead of a link.
- **Best for:** sites with aggressive caching or a CDN that cannot express exclusions, and sites using a short link expiry.

Both modes are fail-safe: the worst possible outcome is a link that is not displayed — never another visitor's link. All download security layers (token, signature, expiry, user and IP binding, download cap and rate limiting) apply identically in both modes; this setting only changes how the link reaches the user, not how strictly it is protected.

## Display Modes

- Text link.
- Download button.
- File status message when unavailable or inactive.

Whether the file size appears next to the title is controlled by the show-file-size setting in the General tab, Button and Link section, and applies to both the text and button modes. When the file size is unknown, no size is displayed.

</div>
