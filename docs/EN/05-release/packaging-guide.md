<div dir="ltr">

# Complete Manual Packaging and Release Guide

[نسخه فارسی](../../FA/05-release/packaging-guide.md)

This guide describes how to build the distribution package (**SD - Link Creator** installable WordPress ZIP) and the update manifest (`update.json`) manually, without depending on automated CI/CD workflows.

---

## 1. Distribution Package Structure

The standard installable WordPress ZIP must adhere to the following layout:

- **Top-level directory inside archive:** `sd-lc/` so that when extracted in WordPress, it is placed in `wp-content/plugins/sd-lc/`.
- **Included files:**
  - All files and directories under `src/` (runtime code, assets, styles, scripts, and compiled translation files).
  - `readme.txt` (standard WordPress plugin repository metadata) placed at the root of the package.
  - `LICENSE` (GPLv2+ license) placed at the root of the package.
- **Excluded development artifacts:**
  - Documentation directory (`docs/`)
  - Test suite directory (`tests/`)
  - Development tools (`tools/`)
  - Composer configuration (`composer.json`)
  - Git files and directories (`.git/`, `.gitignore`, `.gitattributes`)
  - Temporary files, logs, and local backups.

---

## 2. Compatibility Specifications

- **Plugin Version:** `1.0.0`
- **Requires at least:** WordPress `6.0`
- **Tested up to:** WordPress `7.1` (latest stable release)
- **Requires PHP:** `8.2` or later
- **Text Domain:** `secure-downloads`

---

## 3. Package Build Methods (Manual Packaging)

You can build the package using any of the following approaches:

### Method 1: Using the PHP CLI Script

The script is located at `tools/build/release-zip.php`. It creates the ZIP file and, when a version tag is specified, the `update.json` manifest:

```bash
# Build package to default location dist/sd-lc.zip
php tools/build/release-zip.php .

# Build package with update manifest for version 1.0.0
php tools/build/release-zip.php . dist/sd-lc.zip v1.0.0
```

### Method 2: Using the Python 3 Script

The script is located at `tools/build/release-zip.py` and runs with standard Python 3 (no external dependencies):

```bash
# Build package to default location dist/sd-lc.zip
python3 tools/build/release-zip.py .

# Build package with update manifest for version 1.0.0
python3 tools/build/release-zip.py . dist/sd-lc.zip v1.0.0
```

### Method 3: Using Standard Terminal Commands (Shell / Bash / Zip)

You can assemble and compress the package directly using standard shell commands:

```bash
# 1. Create temporary staging directory
mkdir -p /tmp/sd-build/sd-lc

# 2. Copy runtime source tree
cp -r src/* /tmp/sd-build/sd-lc/

# 3. Copy root distribution files
cp readme.txt LICENSE /tmp/sd-build/sd-lc/

# 4. Create ZIP archive
mkdir -p dist
cd /tmp/sd-build
zip -r /path/to/repo/dist/sd-lc.zip sd-lc

# 5. Clean up temporary staging
cd /path/to/repo
rm -rf /tmp/sd-build
```

### Method 4: Manual Packaging in GUI (Windows / macOS / Linux)

1. Create a temporary folder named `sd-lc` outside the repository.
2. Copy all files and folders inside the repository's `src/` directory into this `sd-lc` folder.
3. Copy `readme.txt` and `LICENSE` from the repository root into `sd-lc/`.
4. Compress the `sd-lc` folder into a ZIP archive named `sd-lc.zip` (ensuring `sd-lc/` is the top-level directory inside the ZIP).

---

## 4. Update Manifest (`update.json`)

To enable the in-dashboard update system, `update.json` should be uploaded alongside `sd-lc.zip` in GitHub Releases.

Example `update.json` content for `1.0.0`:

```json
{
  "version": "1.0.0",
  "download_url": "https://github.com/im-JvD/secure-downloads/releases/download/v1.0.0/sd-lc.zip",
  "changelog": "* Secure, token-based download links with a configurable expiry and HMAC signature.\n* Per-file access policies: login requirement, IP lock, user binding, maximum download count, and hourly rate limiting.\n* Local and remote (HTTPS) file delivery through storage provider profiles.\n* A shortcode to render a download link or button inside WordPress content.\n* An in-page login and registration popup for protected files.\n* Structured download event logs with filters, search, and export.\n* Bilingual Persian and English admin interface with Jalali and Gregorian calendars.\n* Safe, bounded data retention for expired tokens and stale logs.\n* Compatibility with WordPress 7.1 and caching layers."
}
```

---

## 5. Pre-Release Checklist

Before building and distributing the final package:

1. **Version Numbers:**
   - `src/sd-lc.php` -> `* Version: 1.0.0` and `define( 'SD_VERSION', '1.0.0' );`
   - `readme.txt` -> `Stable tag: 1.0.0` and `Tested up to: 7.1`
   - `src/includes/core/class-update-checker.php` -> `$info->tested = '7.1';`
   - `CHANGELOG.md` -> section `## [1.0.0]`
2. **Translations:**
   - Run `php tools/i18n/build-translations.php` to verify POT and PO/MO files are synchronized.
3. **Regression Tests:**
   - Run the standalone test suite in `tests/` and confirm all tests pass.
4. **WordPress Verification:**
   - Install `sd-lc.zip` on WordPress (tested on version 7.1 with PHP 8.2+).
   - Activate the plugin and verify dashboard, files, settings, shortcodes, and logs.

---

## 6. GitHub Release Procedure

1. Commit and push all changes to the main branch.
2. Create and push a version tag:
   ```bash
   git tag -a v1.0.0 -m "Release v1.0.0"
   git push origin v1.0.0
   ```
3. Draft a new release on GitHub Releases targeting `v1.0.0`.
4. Attach the generated assets to the release:
   - `sd-lc.zip` (the plugin package)
   - `update.json` (the update manifest)
5. Publish the release.

</div>
