=== WP Object Storage for Azure ===
Contributors: ashutoshpw
Requires at least: 6.8
Requires PHP: 8.2
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offloads WordPress media to Azure Blob Storage with local fallback,
multisite-aware keys, public/CDN or private signed delivery, Site Health
diagnostics, and WP-CLI tools.

== Installation ==

Install a release ZIP and define `WP_OBJECT_ACTIVE_PROVIDER` as `azure`.
Configure the container and delivery settings under Settings > Object Storage
(Azure). Supply credentials only through `AZURE_STORAGE_CONNECTION_STRING` or
`WP_OBJECT_AZURE_CONNECTION_STRING`; the connection string is never stored. For
Microsoft Entra ID, workload identity, or managed identity, define the HTTPS
`WP_OBJECT_AZURE_ACCOUNT_URL` and let the default Azure credential chain resolve
the runtime identity.

The `azure-oss/storage-blob` client is a maintained community fork of Microsoft's
retired PHP Storage SDK. Review that support posture for your deployment.

== Frequently Asked Questions ==

= Are local files deleted automatically? =

No. `wp wp-object azure cleanup-local` is a dry run; add `--execute` only after
reviewing and verifying remote objects.
Missing image-editor or thumbnail-regeneration sources are then restored on
demand from a complete, verified manifest. Use `wp wp-object azure retry-deletes`
to safely retry the site-local remote deletion ledger.

= How does private delivery work? =

An account-key connection string produces one-hour service SAS URLs by default.
A runtime SAS connection string or pre-signed `WP_OBJECT_AZURE_ACCOUNT_URL` is
also supported. `DefaultAzureCredential` alone cannot sign service SAS URLs. If
private mode is selected with only a token identity, Site Health warns and the
plugin keeps serving local URLs. Use public/CDN delivery for that identity, or
supply signing credentials. Align page-cache lifetime with the signed URL TTL.

== Changelog ==

= 2.0.0 =
* Complete PHP 8.2 and WordPress 6.8+ rebuild.
