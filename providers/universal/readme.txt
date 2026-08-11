=== WP Object Storage Universal ===
Contributors: ashutoshpw
Tags: media, cloud storage, s3, compatible, offload
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offload WordPress media to any HTTPS S3-compatible Object Storage service with safe local fallback.

== Description ==

Uploads attachment originals, image derivatives, edited images, audio, video, and documents to any S3-compatible service (including custom endpoints). Each object carries a SHA-256 metadata value; verification requires both that checksum and the recorded byte size to match. Local files are retained unless an administrator explicitly runs the verified cleanup command. Cleanup verifies the complete requested batch before removing any file. Failed manifests and pending deletion of superseded keys keep local delivery active until reconciliation succeeds.

Credentials are never saved in WordPress. Use the AWS SDK credential chain (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, and optional session token). Set the bucket, region, and HTTPS endpoint in Settings; constants and environment variables (`WP_OBJECT_UNIVERSAL_*`) can override them.

Set `WP_OBJECT_ACTIVE_PROVIDER` to `universal`. Configure a CDN base URL for public delivery, or enable private Signature V4 delivery. No object ACL is sent.

WP-CLI commands:

* `wp wp-object universal offload [attachment-id]`
* `wp wp-object universal verify [attachment-id]`
* `wp wp-object universal cleanup-local [attachment-id]` (dry run; add `--execute`)
* `wp wp-object universal restore [attachment-id]`

Private signed URLs default to one hour and should not be stored in page caches beyond their TTL.

== Installation ==

1. Install a release ZIP (source archives do not contain Composer dependencies).
2. Configure external credentials, region, endpoint, and bucket.
3. Select Universal under Settings, test the connection, then upload or backfill media.

== Changelog ==

= 1.0.0 =
* Initial production release.
