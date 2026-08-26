<div dir="ltr">

# Features

[نسخه فارسی](../../FA/01-introduction/features.md)

## File Management

- Register files with title and status.
- Support local protected files.
- Support remote-provider files through `provider`, `profile_id`, and `object_key`.
- Activate or deactivate files without deleting their records.

## Download Links

- Generate controlled internal download links.
- Display links as text or buttons.
- Control whether the file size is shown in the shortcode output, for both text and button modes.
- Control file delivery behavior through admin settings.
- Apply global security policies to generated links.
- Require visitor login or registration through an in-page popup (no page navigation), with green action buttons and localized messages.
- International mobile field at registration with a country dial-code selector (auto-detected from the visitor IP), stored in standard E.164 format together with the ISO country code.

## Providers

- Local Provider for protected files on the same site or server.
- Download Host Provider for secure remote file delivery.
- Connection profiles with write-only handling for `secret_reference`.

## Security

- HMAC signature.
- Link expiration.
- One-time token consumption.
- User and IP binding.
- Rate limiting.
- Remote endpoint validation.
- SSRF protection for remote providers.

## Admin Interface

- A Quick access bar on the plugin dashboard with buttons for Add new file, Manage files, Storage profiles, Settings, Tools and Documentation.
- The Tools button opens the Tools tab directly (backups, exports and the data retention policy) without going through the General tab first.
- Cross-navigation between screens: the settings tab row and the files filter bar carry quick-access buttons too.
- The Documentation link on each screen points at the guide for that section and opens the Persian or English branch according to the site language.

## Reporting

- Structured success and failure logs.
- Filters by status, provider, date range, and search text.
- AJAX pagination.
- Data export from the Tools section.

</div>
