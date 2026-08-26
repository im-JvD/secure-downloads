<div dir="ltr">

# SD - Link Creator

[نسخه فارسی](README.md)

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
- [Packaging and release guide](docs/EN/05-release/packaging-guide.md)

## License

This plugin is licensed under GPLv2 or later. See the [LICENSE](LICENSE) file for details.

</div>
