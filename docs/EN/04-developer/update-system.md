<div dir="ltr">

# WordPress Dashboard Plugin Updates

[نسخه فارسی](../../FA/04-developer/update-system.md)

In the final MVP release, the plugin should be able to check for newer versions from inside the WordPress dashboard and provide the standard WordPress update flow when a new version is available.

## Goal

- Automatically check for new plugin versions from the official release source.
- Display update notices in the WordPress dashboard.
- Provide version information, changelog details, and the release package link.
- Support updates through the standard WordPress update experience.

## Version Source

The version source should be connected to the official plugin release channel. For public release, GitHub Releases is the primary target. Version data should be read from controlled metadata or a manifest so the installed version can be compared with the latest published version.

## Expected Behavior

- The plugin compares the installed version with the published version.
- If a newer version exists, an update notice is shown in the dashboard.
- Version details and changelog information are available.
- The update package is downloaded from the official source.
- If version checking fails, the plugin continues normal operation without disrupting downloads or admin pages.

## Security Considerations

- The update flow should connect only to the official source.
- Retrieved metadata should be validated.
- Version-check failures should not break downloads or admin screens.
- No secrets or administrative data should be sent for version checking.

## Roadmap Placement

This capability is planned for Phase 9.7 together with final packaging, changelog completion, and release preparation.

</div>
