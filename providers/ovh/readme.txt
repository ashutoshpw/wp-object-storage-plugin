=== WP Object Storage for OVHcloud ===
Contributors: ashutoshpw
Tags: media, cloud storage, ovhcloud, s3, offload
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offload WordPress media to OVHcloud Object Storage with safe local fallback.

== Description ==

Uploads attachment originals, image derivatives, edited images, audio, video, and documents to modern OVHcloud S3-compatible Object Storage. It does not support legacy Swift. Each object carries a SHA-256 S3 metadata value; verification requires both that checksum and the recorded byte size to match. Local files are retained unless an administrator explicitly runs the verified cleanup command. Cleanup verifies the complete requested batch before removing any file. Failed manifests and pending deletion of superseded keys keep local delivery active until reconciliation succeeds.

Credentials are never saved in WordPress. Use the AWS SDK credential chain (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, and optional session token). Set the bucket, region, and HTTPS OVHcloud S3 endpoint in Settings; constants and environment variables can override them.

Set `WP_OBJECT_ACTIVE_PROVIDER` to `ovh`. Configure a CDN base URL for public delivery, or enable private Signature V4 delivery. No object ACL is sent.

WP-CLI commands:

* `wp wp-object ovh offload [attachment-id]`
* `wp wp-object ovh verify [attachment-id]`
* `wp wp-object ovh cleanup-local [attachment-id]` (dry run; add `--execute`)
* `wp wp-object ovh restore [attachment-id]`

Private signed URLs default to one hour and should not be stored in page caches beyond their TTL.

== Installation ==

1. Install a release ZIP (source archives do not contain Composer dependencies).
2. Configure external credentials, region, endpoint, and bucket.
3. Select OVHcloud under Settings, test the connection, then upload or backfill media.

== Changelog ==

= 1.0.0 =
* Initial production release.
