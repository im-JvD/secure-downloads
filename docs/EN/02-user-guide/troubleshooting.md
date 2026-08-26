<div dir="ltr">

# Troubleshooting

[نسخه فارسی](../../FA/02-user-guide/troubleshooting.md)

## The download link does not work

- Check that the file is active in "File management" and that its access policies still apply (expiry, download limit, and so on).
- If you use the "fetch on click" delivery mode, the browser must have JavaScript enabled; in a browser without JavaScript a helper message is shown instead of the link.
- For remote files, make sure the "Remote gateway" option is enabled on the Providers tab.

## The link expires too early

Expiry starts when the link is generated. If you set a short expiry and the user clicks late, the link has already expired. For such sites, choose "fetch on click" so the countdown starts at the moment of the click.

## Remote downloads do not work

- The profile endpoint must be HTTPS and valid.
- The "Remote gateway" option must be enabled.
- The object key must be a relative identifier, not a full URL.
- If the server cannot reach the download host, review your DNS and firewall settings.

## "Access denied" or rejected request

This usually means one of the policies was violated: IP mismatch, not logged in, expiry, download limit, or the link was already used. Check the exact status in "Logs and reports".

## A caching layer exposes another user's link

This indicates that the page containing the shortcode is being cached. Configure the cache and CDN exceptions as described in the [production checklist](../03-security/production-checklist.md), or switch the link delivery mode to "fetch on click".

## Settings not applied

- Click "Save settings" after changing any option.
- If the settings screen does not render correctly, clear the browser cache and any WordPress caching plugin cache.

## Database installation or upgrade issue

The plugin keeps the data structure in sync automatically on activation and on upgrade. If you see a database error, make sure the WordPress database user has permission to create tables and alter columns.

</div>
