=== WP Object - IBM Cloud Object Storage ===
Contributors: ashutoshpw
Requires at least: 6.8
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offload WordPress media to IBM Cloud Object Storage with manifests, CLI reconciliation, private delivery, and safe local fallback.

== Description ==

Uploads originals and image derivatives to IBM Cloud Object Storage. Local media is retained unless an administrator explicitly runs the verified cleanup command. Credentials are accepted only through code, environment configuration, the cloud credential chain, or filters.

== Installation ==

1. Install the release ZIP and activate it.
2. Set WP_OBJECT_ACTIVE_PROVIDER to ibm-cloud.
3. Provide bucket and credentials as documented in README.md.
4. Select a delivery mode under Settings > WP Object - IBM Cloud Object Storage.

== Changelog ==

= 1.0.0 =
* Initial production release.
