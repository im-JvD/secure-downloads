<div dir="ltr">

# Admin Documentation Links

[نسخه فارسی](../../FA/04-developer/admin-documentation-links.md)

In the final phases, the plugin admin interface links directly to the official SD - Link Creator documentation so site administrators can reach the relevant guide from inside the WordPress dashboard.

## Goal

- Provide direct documentation access from the dashboard.
- Reduce the need to manually search the GitHub repository.
- Link each admin section to its related documentation page.
- Automatically choose Persian or English documentation based on the site language.

## Dashboard Quick Access

The plugin dashboard quick-access bar carries two documentation entry points: a Documentation button linking to the guide for that screen, and a Plugin Documentation button linking to the official documentation index. The same bar also holds the other navigation buttons (Add new file, Manage files, Storage profiles, Settings and Tools).

If the site language is Persian, the button points to Persian documentation. If the site language is English, it points to English documentation. For unsupported languages, English documentation is used as the default destination.

## Links in Plugin Submenus

All plugin admin screens include a documentation link inside that screen's navigation button group, in addition to the existing tooltips: the quick-access bar on the dashboard, the filter bar on the files screen, and the tab row in settings. (Until phase 9.6 this link rendered beside the page title; it moved into the button group so navigation is grouped in one place.) These links point users to the relevant guide:

- Plugin dashboard to overview and quick start.
- Settings to the Settings guide.
- Files to the File Management guide.
- Providers to the Providers guide.
- Tools to the Tools section of the Settings guide (documenting the DB optimization and export panels).

## Language Selection

Documentation-link language is selected from the WordPress site locale. Persian locales use Persian links. English locales, and any unsupported locale, use English links.

## Roadmap Placement

This capability was implemented in Phase 9.5 together with branding, root README files, and public-documentation integration. In Phase 9.6 the link moved from the title row into each screen's navigation button group.

</div>
