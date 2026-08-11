# WP Object Storage for OVHcloud

A WordPress 6.8+/PHP 8.2+ media-offload plugin for modern OVHcloud S3-compatible Object Storage. It retains local files by default, rewrites URLs only for successfully recorded objects, validates the HTTPS endpoint, does not send object ACLs, and never stores credentials in WordPress.

See [readme.txt](readme.txt) for configuration and commands.

## Development

```sh
composer install
composer check
bun run scripts/build.ts
```

The build emits an installable ZIP with Strauss-prefixed dependencies. The CI MinIO smoke check exercises the SDK-compatible path; run the separate manual workflow for an actual OVHcloud bucket.
