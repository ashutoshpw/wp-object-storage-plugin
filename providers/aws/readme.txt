=== WP Object Storage for AWS ===
Contributors: ashutoshpw
Requires at least: 6.8
Requires PHP: 8.2
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offloads WordPress media to Amazon S3 with local fallback, multisite-aware keys,
public/CDN or private signed delivery, Site Health diagnostics, and WP-CLI tools.

== Installation ==

Install a release ZIP. Define `WP_OBJECT_ACTIVE_PROVIDER` as `aws`. Configure the
bucket, region and delivery settings under Settings > Object Storage (AWS).
Credentials come only from the AWS default credential chain or the optional
`WP_OBJECT_AWS_ACCESS_KEY_ID`, `WP_OBJECT_AWS_SECRET_ACCESS_KEY`, and
`WP_OBJECT_AWS_SESSION_TOKEN` constants. Prefer IAM roles in production.

== Frequently Asked Questions ==

= Are local files deleted automatically? =

No. Local media remains the fallback. `wp wp-object aws cleanup-local` is a dry
run; add `--execute` only after reviewing and verifying remote objects.
Missing image-editor or thumbnail-regeneration sources are then restored on
demand from a complete, verified manifest. Use `wp wp-object aws retry-deletes`
to safely retry the site-local remote deletion ledger.

= Are ACLs used? =

No. Configure bucket policy or a CDN for public delivery. Private delivery uses
Signature V4 presigned URLs; consider page-cache lifetime when choosing the TTL.

== Changelog ==

= 2.0.0 =
* Complete PHP 8.2 and WordPress 6.8+ rebuild.
