<div dir="ltr">

# Frequently Asked Questions

[نسخه فارسی](../../FA/02-user-guide/faq.md)

## Do users ever see the real file path?

No. Downloads travel through the plugin's secure internal endpoint and are validated against a signed token; the user never receives the physical file address.

## Does the plugin support remote files?

Yes. Using the "Download Host Provider", the plugin delivers the file from a secure HTTPS endpoint. The remote path only runs when the "Remote gateway" option is enabled.

## How long are download links valid?

Validity depends on the "Link expiry" setting. After expiry, usage, or a policy violation, the request is rejected.

## Can downloads be restricted to logged-in users?

Yes. Enable "Require login" in the access policy or general settings and the plugin shows an in-page login/registration popup when needed.

## Can I limit the number of downloads?

Yes. "Maximum downloads" and "Hourly rate limit" are configurable and apply to each link or policy.

## Are downloads logged?

Yes. The plugin records successful and failed events, and "Logs and reports" lets you filter and search them. Data export is available from the Tools tab.

## Is the plugin compatible with caching plugins?

Yes. As of version 1.0.1, all pages containing [sd_download] shortcodes are fully cacheable by host caches (LiteSpeed Cache, WP Rocket, etc.) and CDNs by default because download links are requested dynamically on click via AJAX.

## Is the admin interface bilingual?

Yes. The admin interface is Persian and English, and the date-range calendar is Jalali for Persian locales and Gregorian for all other locales.

</div>
