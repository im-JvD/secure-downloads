<div dir="ltr">

# Plugin Overview

[نسخه فارسی](../../FA/01-introduction/overview.md)

SD - Link Creator is designed for WordPress sites that need to move downloads away from direct file URLs and into a controlled delivery layer. Users do not receive direct access to the physical file path. Instead, they receive a secure link that is validated by the plugin before the file is delivered.

## Problem Solved

Direct file links make it difficult to enforce access control, link expiration, download limits, reporting, and user-aware restrictions. SD - Link Creator addresses this through secure tokens, admin-managed policies, provider profiles, and structured event logs.

## Download Flow

1. The site administrator registers a file in the plugin admin area.
2. The plugin displays a download link or button through a shortcode.
3. A signed token is validated when the download is requested.
4. Security policies such as expiration, user binding, IP binding, one-time use, and rate limiting are applied.
5. The file is delivered through the local or remote provider.
6. The result is recorded in the logs.

## Intended Users

- Administrators of file-selling or protected-content websites.
- Websites that need temporary or controlled download links.
- Developers who need a provider-based download architecture.
- Sites that require clear reporting for successful and failed downloads.

</div>
