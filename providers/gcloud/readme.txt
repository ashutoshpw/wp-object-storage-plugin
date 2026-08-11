=== WP Object Storage for Google Cloud ===
Contributors: ashutoshpw
Tags: media, cloud storage, google cloud, offload
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offload WordPress media to Google Cloud Storage with safe local fallback.

== Description ==

Uploads attachment originals, image derivatives, edited images, audio, video, and documents to Google Cloud Storage. Each object carries a SHA-256 custom metadata value; verification requires both that checksum and the recorded byte size to match. Local files are retained unless an administrator explicitly runs the verified cleanup command. Cleanup verifies the complete requested batch before removing any file. Failed manifests and pending deletion of superseded keys keep local delivery active until reconciliation succeeds.

Credentials are never saved in WordPress. Configure Application Default Credentials, workload identity, or `GOOGLE_APPLICATION_CREDENTIALS`; configure the bucket through the settings screen, `WP_OBJECT_GCLOUD_BUCKET`, or `GOOGLE_CLOUD_BUCKET`.

Set `WP_OBJECT_ACTIVE_PROVIDER` to `gcloud`. Configure an explicit HTTPS CDN/public base URL for public delivery, or enable private V4 signed delivery. Until one of those delivery modes is configured, WordPress retains local URLs.

WP-CLI commands:

* `wp wp-object gcloud offload [attachment-id]`
* `wp wp-object gcloud verify [attachment-id]`
* `wp wp-object gcloud cleanup-local [attachment-id]` (dry run; add `--execute`)
* `wp wp-object gcloud restore [attachment-id]`

Private signed URLs default to one hour and should not be stored in page caches beyond their TTL.

== Installation ==

1. Install a release ZIP (source archives do not contain Composer dependencies).
2. Configure external credentials and a bucket.
3. Select Google Cloud under Settings, test the connection, then upload or backfill media.

== Changelog ==

= 1.0.0 =
* Initial production release.
