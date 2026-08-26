<div dir="ltr">

# Provider Contract

[نسخه فارسی](../../FA/04-developer/provider-contract.md)

Providers integrate with the plugin through `SD_Provider_Interface`. This contract defines provider capabilities and how a provider validates a file, retrieves metadata, or prepares a stream.

## Capabilities

Each provider can advertise capabilities such as stream, metadata, remote, or range support. The download handler chooses behavior based on the declared capabilities.

## Local Provider

`SD_Local_Provider` is used for local files and validates paths within the allowed local boundary.

## Download Host Provider

`SD_DownloadHostProvider` is used for secure remote download-host delivery. It validates endpoint, object key, profile status, connection safety, and response size.

## Fail-Closed Principle

If the provider is unknown, the profile is invalid, or required data is missing, the request must be rejected.

</div>
