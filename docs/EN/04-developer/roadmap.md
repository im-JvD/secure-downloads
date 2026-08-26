<div dir="ltr">

# Development Roadmap from Start to MVP

[نسخه فارسی](../../FA/04-developer/roadmap.md)

This roadmap describes the development path of SD - Link Creator from the initial plugin skeleton to the final MVP release. All phases 1 through 9.7 are complete and the MVP has been published as version `1.0.0`.

## Version Status

- Released MVP version: `1.0.0`
- Public product name: SD - Link Creator
- WordPress Text Domain preserved for compatibility: `secure-downloads`

## Phase 1: Skeleton and Bootstrap

Status: Completed

This phase created the plugin's foundational structure. The main plugin file, core constants, plugin paths, loader class, activation class, and deactivation class were prepared. The goal was to provide a stable core that later phases could use for admin features, public features, providers, and migrations.

Main outputs:

- WordPress plugin header and entry file.
- Core constants such as version, plugin file, plugin directory, and plugin URL.
- Loader class for registering actions and filters.
- Main plugin class structure.
- Activation and deactivation hooks.

## Phase 2: Database and Migrations

Status: Completed

This phase introduced the database schema and migration process. The plugin uses dedicated tables for files, tokens, logs, and provider profiles. Migrations keep the database structure aligned with the plugin version during installation and upgrades.

Main outputs:

- Initial table schema.
- Install and upgrade migration hook.
- Database version tracking based on the plugin version.
- Indexes for frequent queries.
- Repository layer for centralized and safe data access.

## Phase 3: General Settings

Status: Completed

This phase introduced the base settings stored in `wp_options`. Settings such as link expiration, IP check, login requirement, maximum downloads, rate limit, chunk size, force download, shortcode display mode, local test mode, signature verification, and user binding are stored in `sd_settings`.

Main outputs:

- Setting keys and defaults.
- Storage through `sd_settings`.
- Sanitization and normalization for admin input.
- Compatibility for security policy snapshots.
- Runtime-ready settings for download handling.

## Phase 4: File Management

Status: Completed

This phase introduced file registration and management in the WordPress admin area. A file can be local or connected to remote-provider metadata. Active and inactive states are part of the file-management model.

Main outputs:

- File registration with title and status.
- Local file path storage.
- Provider, profile, and object-key metadata fields.
- File activation and deactivation.
- Foundation for list filters and search in later phases.

## Phase 5: Security and Tokens

Status: Completed

This phase created the core security layer for downloads. The plugin uses secure tokens and applies policies such as signature verification, expiration, one-time consumption, IP binding, user binding, login requirement, and rate limiting.

Main outputs:

- Secure token generation.
- HMAC signature for sensitive parameters.
- Link expiration support.
- One-time token consumption.
- Optional IP and user checks.
- Access failure logging.
- Rate limiting and maximum download foundations.

## Phase 6: Shortcode and Public UI

Status: Completed

This phase introduced the public interface used to display download links or buttons. Shortcodes allow registered files to be embedded in WordPress posts and pages. Download requests pass through the plugin's internal route instead of exposing direct file access.

Main outputs:

- Download shortcode.
- Text-link and button output modes.
- File status display for unavailable or inactive files.
- Connection between public clicks and secure token validation.
- Public user experience for controlled downloads.

## Phase 7: Download Host Provider and Provider-Based Model

Status: Completed

Phase 7 completed the provider architecture and added remote download-host support. This phase covered provider capability contracts, registry metadata, connection profile security, file-to-provider metadata, and a real remote provider.

Important sub-steps:

- Provider capability contract hardening.
- Safe provider enumeration in the registry.
- Security contract for connection profiles.
- Provider profile table and file metadata fields.
- Provider administration UI.
- File form integration with provider, profile, and object key.
- Safe object-key validation and full-URL rejection.
- Download Host Provider implementation.
- Download handler integration for remote provider delivery.
- Controlled runtime gate for remote downloads.

Main outputs:

- `SD_Provider_Interface` for provider contracts.
- `SD_Local_Provider` for local files.
- `SD_DownloadHostProvider` for HTTPS remote files.
- `SD_Provider_Registry` and resolver for provider selection.
- Connection profiles with write-only `secret_reference` handling.
- Fail-closed behavior for unknown providers or incomplete data.

## Phase 8: Logs and Reporting

Status: Completed

Phase 8 introduced structured download events and admin reporting. The plugin records successful requests, token errors, provider errors, file errors, and other important outcomes with a stable taxonomy.

Important sub-steps:

- Event taxonomy definition.
- Query layer for reports.
- Dashboard summary and latest events.
- AJAX pagination and interactive filters.
- Date, status, provider, and search filters.
- Log query indexing and performance improvements.

Main outputs:

- Readable admin reports.
- Bounded and controlled log queries.
- Pagination without full page reloads.
- Data export readiness for Tools.

## Phase 9.0: Settings and Tools Redesign

Status: Completed

Phase 9.0 transformed the settings area into a modern tabbed interface. Settings were organized into General, Providers, and Tools, with an internal sidebar and independent content panel for each tab.

Important sub-steps:

- 9.0.0: Settings UI foundation.
- 9.0.1: Real General tab form.
- 9.0.2: Providers tab with profile editor.
- 9.0.3: Tools tab for maintenance and data export.

Main outputs:

- Two-column settings UI.
- AJAX settings saving.
- Provider profile management without full page reloads.
- Maintenance and export tools.
- Existing setting keys preserved for compatibility.

## Phase 9.1: General Consolidation and Responsive Fixes

Status: Completed

Phase 9.1 simplified the General tab and moved the remote-download activation option to Providers. Mobile and tablet layout issues were also corrected so the internal sidebar becomes a full-width horizontal scroll strip and the detail panel fills the available width.

Main outputs:

- Removed duplicate profile-management section from General.
- Moved `sd_remote_downloads_enabled` to the Providers Activate Gateway section.
- Centered the settings container on desktop while preserving its width.
- Fixed sidebar and content width on mobile.
- Removed the duplicate Add Profile item from the Providers sidebar.
- Updated plugin version to `9.1`.

## Phase 9.2: Public Documentation and Roadmap Restructure

Status: Completed

This phase prepared the documentation for public GitHub release. It introduced bilingual Persian and English documentation, moved the runtime plugin source into `src`, and separated user-facing documentation from internal-only details. The roadmap was rewritten from Phase 1 to MVP, and two planned capabilities were added to Phases 9.3 and 9.5 at the end of this phase.

Main outputs:

- `docs/FA` and `docs/EN` structure.
- Move runtime plugin source into `src` while keeping `docs` and `tests` outside the plugin source.
- Complete Persian and English introductions.
- User, security, and developer documentation.
- Cross-language links in documents.
- No emoji usage in documentation.
- RTL Persian documents and LTR English documents.

## Phase 9.3: Source Cleanup and Feature Finalization

Status: Completed

This phase cleaned and audited the plugin source for public release and added the last presentation capability before translation. All phase and stage markers were removed from file headers and inline comments and rewritten as behavioral descriptions, the dead SD_Files class file was identified and removed, a stale user-facing string that still promised a phase 7.8 runtime hookup was corrected, and the emoji admin UI icons were replaced with lightweight SVG icons. The show-file-size-in-shortcode-output toggle was also implemented in this phase, before the language files are generated, so the translation files are complete from the start.

Main outputs:

- Remove unnecessary source comments and docblocks.
- Remove phase references from source file headers (76 references across 15 files).
- Verify absence of internal generation or development-tool references (confirmed: none existed).
- Remove the unused src/includes/core/class-files.php file (the SD_Files class was never loaded or referenced).
- Preserve runtime behavior and internal compatibility.
- Add the show-file-size-in-shortcode-output toggle with the key `shortcode_file_size` and a default of enabled, in the General tab, Button and Link section, directly below the shortcode output display mode setting. This option controls whether the file size is displayed in both the text and button shortcode output. The setting is presentation-only, is not included in the security policy snapshot, requires no database change, and its default preserves the current behavior.
- Fix the Download Host Provider description string that still referenced phase 7.8 and replace the development placeholder domain in the remote provider User-Agent with the official plugin URI.
- Replace the emoji admin UI icons with lightweight stroke-based SVG icons with a white background in both normal and active states.

## Phase 9.4: WordPress i18n and Language Files

Status: Completed

All user-facing strings were audited and wrapped with the standard WordPress signatures (`__`, `esc_html__`, `esc_html_e`, `esc_attr__`, `esc_attr_e`, plus `_x` for the Jalali calendar weekday initials) under the unchanged `secure-downloads` Text Domain. The previously hardcoded English download-denial messages were normalized to Persian msgids and carry a full English translation. Outputs: `secure-downloads.pot` with 399 entries, identity `secure-downloads-fa_IR.po/.mo`, and complete `secure-downloads-en_US.po/.mo` under `src/languages/`. The same phase also changed the denial UX: instead of leaving the page for a bare wp_die screen, a read-only pre-validation endpoint (no token consumption, sharing the exact handler policy chain) powers a timed red in-page notification for errors and a success toast for started downloads that begin without any navigation; the no-JavaScript fallback keeps the localized wp_die page.

Fallback note: gettext returns the msgid (Persian, the source language) for any untranslated string, so the English fallback guarantee is delivered by shipping a 100% complete `secure-downloads-en_US.mo`; completeness is enforced at build time and asserted in the test suite.

In the sandbox (no system PHP, gettext or wp-cli), the POT extractor and the MO compiler were implemented in dependency-free PHP inside `tools/i18n/` (kept in the repo for reproducible rebuilds) and executed through the temporary `@php-wasm/cli` runtime.

Main outputs:

- POT file (`src/languages/secure-downloads.pot`) with 399 msgids (380 Persian + 19 English, including 7 msgctxt strings).
- Persian and English PO/MO files using the standard WordPress naming scheme.
- Shared `SD_Download_Handler::evaluate_download_request()` policy method and the public `sd_prepare_download` endpoint for in-page error notifications and download success toasts, with toast styles in the public stylesheet.
- A `translators:` comment for all 15 placeholder strings.
- The `tests/test-9.4-i18n-language-files.php` test suite.

Note: the plugin display names change in Phase 9.5. Renamed strings such as the menu title and admin page titles must be refreshed in the language files with the `tools/i18n/` toolchain after the branding phase.

## Phase 9.5: Branding Rename to SD - Link Creator and GitHub README Files

Status: Completed

This phase changed the public plugin name to SD - Link Creator. Internal class names, function names, options, and database tables stayed unchanged for compatibility. Root README files were created for public GitHub presentation, and the plugin admin interface was connected to the official documentation so administrators can open the guide for the current section directly from the WordPress dashboard. In the same phase two date-range UI bugs were fixed: the range popup became direction-aware (in LTR it opens towards the right, away from the admin sidebar) and its calendar became Jalali for Persian locales and Gregorian/international for every other locale. New and renamed strings were refreshed into POT/PO/MO with the `tools/i18n/` toolchain and the plugin version was bumped to `9.5`.

Target outputs:

- Plugin Name changed to SD - Link Creator.
- Public UI and documentation updated to the new name.
- Admin menu and admin page display names changed from `Secure Downloads` to `SD - LC`, aligned with the Plugin Name change to SD - Link Creator. The menu slug, page slugs, Text Domain, class names, function names, options, and database tables remain unchanged.
- Refresh the language files for the display strings renamed in this phase.
- Persian `README.md` in the repository root.
- English `README_en.md` in the repository root.
- README links to the bilingual documentation.
- Add a Plugin Documentation button to the plugin dashboard quick-access area.
- Add related documentation links to all plugin submenus alongside the existing tooltips.
- Select documentation-link destination by site language: Persian for Persian locales, English for English or unsupported locales.

Completed outputs:

- Core plugin file renamed from `src/secure-downloads.php` to `src/sd-lc.php` in step with the branding; documentation and test references were updated.

- Plugin Documentation button in the dashboard quick-access bar and a Documentation link in the title row of every admin screen (dashboard, files, and all three settings tabs), each mapped to its related guide with the FA/EN branch chosen by site language.
- Direction-aware date-range popup: in LTR it anchors left and opens towards the right so it never hides under the admin sidebar.
- Locale-aware date-range calendar: Jalali for `fa_*`, Gregorian (Sunday-first week) elsewhere; both weekday-initial sets via `_x()` and month names routed through i18n and the language catalogue.
- Full POT/PO/MO refresh via `tools/i18n/` (422 catalogue entries) and the regression suite `tests/test-9.5-branding-docs-calendar.php`.

## Phase 9.6: Safe Data Maintenance and Final Hardening

Status: Completed

This phase focused on safe cleanup of old data, the cache policy for personalized links, download headers, and closing the remaining risky paths. Its main security outcome is making the single-use link immune to caching layers: previously, if a caching plugin or CDN stored the page carrying the shortcode, the first visitor's link was served to everyone.

Completed outputs:

- Data retention policy with three settings keys (`auto_cleanup_enabled`, off by default; `retention_tokens_days`, 30 days; `retention_logs_days`, 90 days) and the daily `sd_daily_maintenance` cron event.
- Age-based, bounded cleanup: only used or expired tokens past the configured age are deleted (never a valid one), and every delete statement is `LIMIT`-bounded with a cap on batches per run so large tables never take a long write lock.
- A "Data retention policy" panel on the Tools tab with AJAX save, a manual run button, and the outcome of the last run.
- The `SD_Cache_Policy` class: standard cache-exclusion constants (`DONOTCACHEPAGE` and friends), the LiteSpeed action, explicit `no-store`/`private`/`Pragma: no-cache` headers and the extensible `sd_mark_response_uncacheable` action. Marking happens both on `template_redirect` (shortcode detection in content) and during shortcode rendering, so page builders and widgets are covered too.
- The `shortcode_link_mode` setting: `inline` (default, preserving the no-JavaScript behavior) and `deferred` (no token in the HTML at all; the link is fetched on click from the uncacheable `sd_issue_download_link` endpoint, and without JavaScript no link is shown rather than another visitor's link).
- Download header fixes: removed the `Pragma: public` contradiction next to `no-store`, added `private`, and added the standard `filename*=UTF-8''` parameter for non-Latin file names.
- Fail-closed remote gateway across all three layers (shortcode, public endpoint and handler) through the shared `SD_Settings::is_remote_downloads_enabled()` source of truth.
- Production guard for local test mode: neutralized on a `production` environment (even when the toggle or filter enables it) and unlockable only through the `SD_ALLOW_LOCAL_TEST_MODE` constant in `wp-config.php`; the duplicated provider logic now delegates to the shared source of truth.
- Production checklist rewritten to separate "covered by code" from "operator action", with new cache and CDN exclusion guidance.
- Refreshed POT/PO/MO (439 entries) and the `tests/test-9.6-retention-cache-hardening.php` regression suite.

## Phase 9.7: Final Tests, Packaging, and MVP Release

Status: Completed

This was the final phase before public release. The user documentation was rewritten as a product manual, the source was cleaned up and the repository/update configuration was centralized in a single point, the standard distribution files (`readme.txt`, `LICENSE`, `CHANGELOG`) were added, the in-dashboard update system was implemented, and the plugin version was bumped to `1.0.0`.

Delivered outputs:

- Full source audit and cleanup (dead code and development comments removed).
- Centralized repository owner/slug, documentation path and update source in `src/includes/config.php` and `SD_Plugin_Config`.
- Rewrote the user documentation as a product manual and added troubleshooting and FAQ guides.
- Added the standard WordPress `readme.txt`, the `LICENSE` file (GPLv2+) and a product-oriented `CHANGELOG.md`.
- Added `License` and `License URI` headers to the plugin.
- Implemented automatic version checking from the official release source, a dashboard update notice and the standard WordPress update path.
- Added a release packaging script and a GitHub Actions release workflow (both excluded from the package).
- Bumped the version to `1.0.0` and aligned every reference (header, `SD_VERSION`, language files, readme.txt, tests).
- Added the `test-9.7-update-system.php` and `test-9.7-release-packaging.php` regression suites.

</div>
