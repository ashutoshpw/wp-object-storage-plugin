# WP Object Storage for Google Cloud

A WordPress 6.8+/PHP 8.2+ media-offload plugin built around Google Cloud Storage's official PHP client. It retains local files by default, rewrites URLs only for successfully recorded objects, and never stores credentials in WordPress.

See [readme.txt](readme.txt) for configuration and commands.

## Development

```sh
composer install
composer check
bun run scripts/build.ts
```

The build script installs production dependencies, prefixes third-party namespaces with Strauss, and emits an installable ZIP in `build/`. Run the live smoke workflow manually with repository/environment secrets; it is intentionally not a pull-request gate.
