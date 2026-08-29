# SD - Link Creator

<br>
<br>

<p align="center">
  <img src="https://img.shields.io/badge/License-GPL%20v2-yellow?style=flat-square" alt="License: GPLv2" />
  <img src="https://img.shields.io/badge/WordPress-6.0%2B-21759B?style=flat-square&logo=wordpress&logoColor=white" alt="WordPress 6.0+" />
  <img src="https://img.shields.io/github/stars/im-JvD/secure-downloads?style=flat-square" alt="GitHub stars" />
  <img src="https://img.shields.io/github/issues/im-JvD/secure-downloads?style=flat-square" alt="GitHub issues" />
  <img src="https://img.shields.io/github/last-commit/im-JvD/secure-downloads?style=flat-square" alt="Last commit" />
</p>

<p align="center">
  <a href="https://t.me/WpGit">
    <img src="https://img.shields.io/badge/Telegram-Channel-26A5E4?style=flat-square&logo=telegram&logoColor=white" alt="Telegram Channel" />
  </a>
  <a href="https://ble.ir/WpGit">
    <img src="https://img.shields.io/badge/Bale-Channel-00A39B?style=flat-square" alt="Bale Channel" />
  </a>
  <a href="https://wpgit.ir/landing/secure-downloads/">
    <img src="https://img.shields.io/badge/Website-wpgit.ir-black?style=flat-square&logo=google-chrome&logoColor=white" alt="Website" />
  </a>
  <img src="https://img.shields.io/github/downloads/im-JvD/secure-downloads/total?style=flat-square" alt="GitHub downloads (total)" />
</p>

<div dir="ltr" align="center">

[نسخه فارسی](README.md)
</div>

<div dir="ltr" align="left">
SD - Link Creator is a WordPress plugin for creating secure, controlled, and auditable download links. Users never receive the physical file path; every download request travels through the plugin's secure internal endpoint, is validated against a signed token, and is then delivered by the local or remote provider.

## Key Features

- Secure download links with signed tokens and configurable expiry.
- Per-file access policies: login requirement, IP lock, user binding, download count limit, and hourly rate limiting.
- Local and remote file management through storage provider profiles.
- A shortcode for rendering the download link or button in WordPress content.
- Structured event logs with status, provider, search, and date-range filters in the admin dashboard.
- Bilingual Persian and English admin UI; the date-range calendar is Jalali for Persian locales and Gregorian for all other locales.
- Direct links to the guide for each admin screen, following the site language.

## Quick Start

1. Place the plugin folder in the WordPress plugins directory and activate the plugin.
2. Register your file from the "SD - LC" admin menu and configure its access policies.
3. Insert the file download shortcode into a post or page.

## Documentation

The complete bilingual installation and usage guide lives in the [docs](docs/README_en.md) folder:

- [Plugin overview](docs/EN/01-introduction/overview.md)
- [Installation](docs/EN/02-user-guide/installation.md)
- [Plugin settings](docs/EN/02-user-guide/settings.md)
- [File management](docs/EN/02-user-guide/files.md)
- [Download providers](docs/EN/02-user-guide/providers.md)
- [Shortcodes](docs/EN/02-user-guide/shortcodes.md)
- [Logs and reports](docs/EN/02-user-guide/logs.md)
- [Security layers](docs/EN/03-security/security-layers.md)

## License

This plugin is licensed under GPLv2 or later. See the [LICENSE](LICENSE) file for details.

</div>
