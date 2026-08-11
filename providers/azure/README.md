# WP Object Storage for Azure

Production-oriented Azure Blob Storage media offloading for WordPress 6.8+ and
PHP 8.2+. Local files remain available as fallback, and credentials are consumed
only from the runtime environment. Private delivery requires an account-key
connection string, a connection string containing SAS, or a pre-signed account
URL; `DefaultAzureCredential` by itself cannot sign private delivery URLs.

This plugin uses `azure-oss/storage-blob`, a maintained community fork of the
retired Microsoft PHP Storage SDK. See `readme.txt` for configuration and CLI
usage.

Multisite blog switches discard the cached Blob client so each site's account,
container, and key configuration is isolated. Files removed by an explicit
`cleanup-local --execute` can be restored on demand when WordPress requests a
missing image editing or regeneration source. Failed remote deletions are kept
in a site-local option ledger and retried during reconciliation/deletion or with
`wp wp-object azure retry-deletes`; active manifest keys are never ledger-deleted.

## Extension hooks

The suite-wide contract is: `wp_object_provider_config($config, $provider)`,
`wp_object_object_key($key, $relative, $attachment_id, $provider)`,
`wp_object_delivery_url($url, $key, $attachment_id, $provider)`,
`wp_object_offloaded($attachment_id, $key, $object, $provider)`,
`wp_object_offload_failed($attachment_id, $key, $error_code, $provider, $throwable)`,
and `wp_object_deleted($attachment_id, $key, $provider)`. The uploaded object
argument is the manifest entry containing key, size, SHA-256, content type,
ETag, and status. Error codes are stable and provider messages are redacted.

## Development

Run `composer install`, then `composer check`. The integration workflow exercises
the built plugin against Azurite. Live Azure smoke testing is manual and uses an
isolated prefix supplied through repository secrets.
