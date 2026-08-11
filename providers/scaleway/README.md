# WP Object - Scaleway Object Storage

A production-oriented WordPress media offloader for [Scaleway Object Storage](https://www.scaleway.com/cloud/storage/) on WordPress 6.8+ and PHP 8.2+.

The plugin keeps local files by default and changes URLs only after every file represented by an attachment manifest has reached object storage. It never stores credentials in WordPress.

## Configuration

Install the release ZIP, then define the following in `wp-config.php` or equivalent environment configuration:

```php
define( 'WP_OBJECT_ACTIVE_PROVIDER', 'scaleway' );
define( 'WP_OBJECT_SCALEWAY_BUCKET', 'media-bucket' );
define( 'WP_OBJECT_SCALEWAY_REGION', 'fr-par' ); // fr-par, nl-ams, pl-waw, or it-mil.
define( 'WP_OBJECT_SCALEWAY_ACCESS_KEY', getenv( 'WP_OBJECT_SCALEWAY_ACCESS_KEY' ) );
define( 'WP_OBJECT_SCALEWAY_SECRET_KEY', getenv( 'WP_OBJECT_SCALEWAY_SECRET_KEY' ) );
```

Configure a HTTPS public/CDN base URL in Settings > WP Object - Scaleway Object Storage, or select private delivery. Private signed URLs default to one hour and must not be placed in page caches longer than their TTL. Secrets may also be supplied by the `wp_object_provider_config` filter.

## Operations

```bash
wp wp-object scaleway offload 123
wp wp-object scaleway verify --all
wp wp-object scaleway cleanup-local 123       # dry run
wp wp-object scaleway cleanup-local 123 --execute
wp wp-object scaleway restore 123
```

`cleanup-local` verifies every recorded object before removing anything. Uninstalling the plugin never deletes remote objects.

## Extension hooks

All provider plugins expose the same argument order:

- `wp_object_provider_config($config, $provider)`
- `wp_object_object_key($key, $relative, $attachment_id, $provider)`
- `wp_object_delivery_url($url, $key, $attachment_id, $provider)`
- `wp_object_offloaded($attachment_id, $key, $object, $provider)`
- `wp_object_offload_failed($attachment_id, $key, $error_code, $provider, $throwable)`
- `wp_object_deleted($attachment_id, $key, $provider)`

Failure codes persisted in manifests are generic; provider exception text is never stored.


## Development

Run `composer install`, `composer prefix-dependencies`, and `bun run bin/build.mjs`. The release archive contains scoped production dependencies. Live-provider tests require repository secrets and are manual by design.
