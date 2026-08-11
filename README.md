# WP Object Plugin

A tested monorepo for the provider-specific WordPress object-storage plugins in this project.

Each provider remains an independently installable plugin under `providers/` with its own Composer lockfile, source, tests, CLI, documentation, and release builder:

- `gcloud` — Google Cloud Storage
- `ovh` — OVHcloud Object Storage
- `aws` — Amazon S3
- `azure` — Azure Blob Storage
- `dreamhost` — DreamObjects
- `scaleway` — Scaleway Object Storage
- `ibm-cloud` — IBM Cloud Object Storage
- `universal` — provider-neutral S3-compatible storage for AWS-compatible endpoints such as MinIO, Cloudflare R2, Wasabi, Backblaze B2, or private platforms

The `universal` plugin is the any-platform option: configure an HTTPS S3-compatible endpoint, region, bucket, and external AWS-compatible credentials. The platform-specific plugins remain preferable when they provide provider-native authentication or delivery behavior.

Run a provider’s checks from its directory with `composer check` (or `composer lint && composer analyse && composer test` for the DreamHost, Scaleway, and IBM Cloud packages). Credentials are configuration-only and are never committed.

The root GitHub Actions workflow runs every provider’s locked dependency validation, audit, coding standards, static analysis, and PHPUnit suite. Packaging jobs build provider ZIPs from their provider directories. This checkout intentionally has no remote origin yet; add the new GitHub origin before publishing the monorepo.
