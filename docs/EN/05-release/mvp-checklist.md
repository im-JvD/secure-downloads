<div dir="ltr">

# MVP Checklist

[نسخه فارسی](../../FA/05-release/mvp-checklist.md)

This checklist was used to publish version `1.0.0`. Items marked **Verified by code** are asserted by the automated regression suite (see `tests/test-9.7-release-packaging.php` and `tests/test-9.7-update-system.php`); items marked **Operator action** must be reviewed or configured by the site administrator at deploy time.

## Product

- Public plugin name is SD - Link Creator. **Verified by code**
- Plugin header version and `SD_VERSION` are `1.0.0`. **Verified by code**
- Persian and English README files exist in the repository root. **Verified by code**
- Persian and English documentation are complete and cross-linked. **Verified by code**
- The documentation button exists in the dashboard quick-access area. **Verified by code**
- Plugin submenus link to the related documentation based on the site language. **Verified by code**

## Source

- Source files are free from unnecessary development comments. **Verified by code**
- Source file headers do not reference phase numbers. **Verified by code**
- UI strings are compatible with WordPress i18n. **Verified by code**
- Unused files and temporary artifacts are not included in the final package. **Verified by code**
- Repository owner/slug, documentation path and update source come from a single configuration point. **Verified by code**

## Security

- Local test mode is disabled in production. **Verified by code**
- Remote gateway is enabled only when needed. **Verified by code**
- Secrets are not displayed in UI or outputs. **Verified by code**
- Download and cache headers have been reviewed. **Verified by code**

## Release

- Changelog is complete. **Verified by code**
- Full compatibility with the latest WordPress release (7.1) and PHP 8.2+ requirement. **Verified by code**
- Automatic plugin version checking from the official release source is enabled. **Verified by code**
- Dashboard update notices for newer versions have been reviewed. **Verified by code**
- Final package is built from the ready-to-run contents of `src` following the [packaging guide](packaging-guide.md). **Verified by code**
- `composer.json` is excluded from the final package. **Verified by code**
- Final package can be installed and activated. **Operator action**
- Installation, settings, files, providers, shortcode output, and logs have been manually reviewed. **Operator action**

</div>
