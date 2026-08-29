<div dir="ltr">

# File Management

[نسخه فارسی](../../FA/02-user-guide/files.md)

The Files section lets administrators register and manage downloadable files. Each file has a title, status, provider, and the metadata required for secure delivery.

## Files List

The files list matches the plugin dashboard: a card-style filter bar on top, followed by the files table styled exactly like the events table.

- **Filters:** provider, status and search (by title, file ID or Object Key). There is no date range here, because files are not time-stamped events.
- **Buttons in the same bar:** Add new file, Apply filter and Clear filters, plus quick links to the Dashboard and Settings.
- **Table:** ID, title (links to the editor), provider, profile/source, a ready-to-copy shortcode, the status as a coloured badge, and the edit/delete actions.

## Local Files

For local files, the file path is stored within the allowed Local Provider boundary. The plugin does not expose the direct file URL to users.

## Remote Files

For remote files, the file is identified by `provider`, `profile_id`, and `object_key`. The `object_key` must be a relative identifier and must not be a full URL.

## File Status

- Active files can be downloaded when all security policies allow the request.
- Inactive files are rejected during download requests.

## Search and Filters

The files list supports provider filters, status filters, search, and pagination so larger file libraries can be managed more easily.

</div>
