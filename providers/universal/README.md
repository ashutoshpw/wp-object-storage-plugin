# WP Object Storage Universal

A WordPress 6.8+/PHP 8.2+ provider-neutral media-offload plugin for any HTTPS S3-compatible object-storage service. It retains local files by default, rewrites URLs only for successfully recorded objects, validates the endpoint, does not send object ACLs, and never stores credentials in WordPress.

See [readme.txt](readme.txt) for configuration and commands.

## Development

```sh
composer install
composer check
bun run scripts/build.ts
```

The build emits an installable ZIP with Strauss-prefixed dependencies. Configure the endpoint, region, bucket, and AWS-compatible credentials for AWS, MinIO, Cloudflare R2, Backblaze B2, Wasabi, or another S3-compatible service.
