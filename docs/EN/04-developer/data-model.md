<div dir="ltr">

# Data Model

[نسخه فارسی](../../FA/04-developer/data-model.md)

The plugin data model is built around files, tokens, logs, settings, and provider profiles. Current table and option names are preserved for compatibility.

## Settings

General settings are stored in `wp_options` under `sd_settings`. The independent `sd_remote_downloads_enabled` option controls the remote-download gateway, and `sd_last_cleanup` records the outcome of the most recent data cleanup for display in the Tools panel.

The data retention policy is defined by three keys inside `sd_settings`: `auto_cleanup_enabled` (off by default), `retention_tokens_days` (30) and `retention_logs_days` (90). The shortcode link delivery mode is controlled by `shortcode_link_mode` (`inline` or `deferred`). None of these keys enter the signed token policy snapshot, so already-issued links stay valid.

## Scheduling

The daily `sd_daily_maintenance` event is registered on activation and removed on deactivation or uninstall. Its callback deletes nothing until `auto_cleanup_enabled` is switched on.

## Files

A file record contains information such as title, local file path or remote metadata, provider, profile, and status. For remote files, `object_key` is the relative file identifier in the provider.

## Provider Profiles

Profiles define how each provider connects to a file source. Sensitive information is not rendered back into the admin UI.

## Tokens

Tokens control access to downloads and can contain security-policy information such as expiration, consumption state, and limits.

## Logs

Logs record download events using a stable taxonomy so reporting, filtering, and error review remain consistent.

## User Metadata

When a visitor registers through the login-required download popup, the following values are stored in user metadata:

- `sd_full_name` — the entered full name (also applied to the user's `display_name`).
- `sd_mobile` — the mobile number in E.164 format (e.g. `+989123456789` or `+31612345678`).
- `sd_mobile_country` — the country code as an ISO 3166-1 alpha-2 value (e.g. `IR` or `NL`), coming from the mobile field's country selector.

</div>
