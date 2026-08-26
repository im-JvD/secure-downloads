<div dir="ltr">

# Settings

[نسخه فارسی](../../FA/02-user-guide/settings.md)

The settings page contains three top-level tabs: General, Providers, and Tools. The interface is responsive. On mobile screens, the internal sidebar becomes a horizontal scrollable strip.

## General

This tab controls the global download policy.

### Button and Link

- Shortcode display mode: text or button.
- Show or hide the file size in the shortcode output. This option applies to both the text and button modes and is enabled by default.
- Download link delivery method: a two-state switch offering Inline (default, the ON side) and Fetch on click. In Inline mode the signed link is created while the page renders and embedded in the HTML, and it works without JavaScript. In Fetch on click mode no token is written into the HTML and the link is only created at click time through an uncacheable route; this is recommended for sites with aggressive caching or a CDN that cannot express exclusions, and when the link expiry is short. See the [production checklist](../03-security/production-checklist.md) for details.
- Force download instead of inline browser display.
- Link expiration.
- Local test mode for development environments. This option is not suitable for production and is neutralized automatically when WordPress reports the site environment as `production`.

### Token Access and Limits

- IP check.
- Login requirement.
- Maximum downloads.
- Hourly rate limit.
- Chunk size for file delivery.
- Signature verification.
- User binding.

## Providers

This tab manages provider profiles and the remote-download gateway.

- The Activate Gateway section controls whether remote downloads are allowed at runtime.
- The Add New Profile button is placed in the Providers header.
- Each profile can be Local or Download Host.

## Tools

This tab provides maintenance and export tools. Besides the tabs at the top of the page, the Tools button in the dashboard quick-access bar opens this tab directly.

- Safe cleanup of old data according to configured policies.
- Export of report data.
- Administrative operations without directly changing core security settings.

### Data Retention Policy

This is its own sub-section in the Tools tab, listed directly below Database optimization. The difference between the two: the optimization cards are one-off manual actions, while this section defines the standing policy that the scheduled cleanup applies.

- **Daily automatic cleanup:** off by default; nothing is deleted automatically until you enable it.
- **Token retention age:** 30 days by default. Only a used or expired token past that age is removed; a valid token is never deleted.
- **Log retention age:** 90 days by default.
- **Run cleanup:** performs the same operation manually and immediately.

Saving and resetting this section use the same "Save settings" and "Reset settings" buttons in the tab header as the General tab. A reset here restores only the three retention keys; it never touches the General security settings or the remote gateway.

A value of zero for either age means "do not clean up automatically". Deletion always runs in bounded batches so large tables are not disrupted, and the outcome of the last run is shown in the same panel. The last-run date and time follow WordPress's own Date Format and Time Format settings (Dashboard → Settings → General) and the site timezone, so a calendar plugin (for example a Jalali one) converts them just like everywhere else in WordPress. Date and time are separated by a dash. The same rule applies to the event table on the plugin dashboard.

</div>
