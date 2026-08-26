<div dir="ltr">

# Architecture at a Glance

[نسخه فارسی](../../FA/01-introduction/architecture.md)

SD - Link Creator keeps download control in the site administrator's hands by separating the file-delivery path from the direct one. In this model, the link a user sees does not point to the file itself; it points to WordPress's secure internal endpoint, which applies every access policy before the file is delivered.

## Registering and publishing a link

1. The administrator registers the file in "File management" and sets its access policies.
2. The plugin renders the download link or button in WordPress content via a shortcode. The link carries a signed token and an expiry.

## Validating the request

On click, before delivering the file the plugin checks:

- The token signature is valid and not expired.
- The access policies apply: user login, IP match, user binding, download limit, and hourly rate limit.
- The file exists, is active, and carries the metadata required by its provider.

## Delivering the file

After approval, the file is delivered from one of two paths:

- **Local Provider:** files stored on the site or an allowed server path.
- **Download Host Provider:** files retrieved from a secure HTTPS endpoint.

In both paths the user never sees the physical file address, and connection secrets are never exposed in the browser or the logs.

## Event logging and reporting

The outcome of every request (successful or failed) is recorded with the relevant details, and the administrator can filter and search them in "Logs and reports".

## Configuration and maintenance

Settings are organized in three main areas: "General", "Providers", and "Tools". Tools provides backup, data export, and a safe retention policy so that stale data is never removed without the administrator's decision.

</div>
