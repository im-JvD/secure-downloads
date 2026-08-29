<div dir="ltr">

# Download Providers

[نسخه فارسی](../../FA/02-user-guide/providers.md)

SD - Link Creator uses a provider-based delivery model. Files can be delivered from the local site or from a remote download host without removing the plugin's security controls.

## Local Provider

The Local Provider is used for files stored on the same site or within an allowed server path. It is suitable for protected internal files.

## Download Host Provider

The Download Host Provider connects to a secure remote endpoint. Runtime remote delivery is allowed only when the Activate Gateway option is enabled in the Providers tab.

## Connection Profiles

A profile contains data such as unique key, name, provider type, endpoint, base path, status, and optionally `secret_reference`.

## Secret Handling

`secret_reference` is managed as write-only data. The stored value is not rendered in forms or admin AJAX responses. Only the set or unset state is displayed.

## Production Note

For production environments, remote endpoints must use HTTPS and local test options must remain disabled.

</div>
