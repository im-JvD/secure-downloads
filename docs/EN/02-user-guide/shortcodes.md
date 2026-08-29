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

## Link Delivery and Caching (Version 1.0.1)

As of version 1.0.1, all shortcodes use deferred click-time delivery:
- No credentials in page HTML (`href="#"`), making pages 100% cacheable across all host caches and CDNs.
- Clicking requests a dynamic link via AJAX, with file download quotas and expiry enforced in real time.
- Fallback notice is managed via `html.sd-js` without HTML optimizer breakage.
- The public script is automatically exempted from JavaScript delay/defer optimizations.

## Display Modes

- Text link.
- Download button.
- File status message when unavailable or inactive.

Whether the file size appears next to the title is controlled by the show-file-size setting in the General tab, Button and Link section, and applies to both the text and button modes. When the file size is unknown, no size is displayed.

</div>
