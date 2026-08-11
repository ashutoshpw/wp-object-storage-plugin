# WP Object Storage for AWS

Production-oriented Amazon S3 media offloading for WordPress 6.8+ and PHP 8.2+.
Local files are retained by default and remain usable whenever remote storage is
unavailable. Secrets are accepted only from the AWS credential chain or runtime
constants; they are never saved in WordPress options.

See `readme.txt` for configuration and CLI usage. The plugin intentionally sends
no object ACLs and never disables TLS verification.

Multisite blog switches discard the cached S3 client so each site's bucket and
key configuration is isolated. Files removed by an explicit `cleanup-local
--execute` can be restored on demand when WordPress requests a missing image
editing or regeneration source. Failed remote deletions are retained in a
site-local option ledger and retried during reconciliation/deletion or with
`wp wp-object aws retry-deletes`; active manifest keys are never ledger-deleted.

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
the built plugin against MinIO. Live AWS smoke testing is manual and uses an
isolated prefix supplied through repository secrets.
