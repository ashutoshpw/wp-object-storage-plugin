<?php
/**
 * Plugin Name: WP Object Storage for Azure
 * Plugin URI:  https://github.com/ashutoshpw/wp-object-azure
 * Description: Reliably offloads WordPress media to Azure Blob Storage while retaining local fallback copies.
 * Version:     2.0.0
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * Author:      Ashutosh
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:  https://github.com/ashutoshpw/wp-object-azure
 * Text Domain: wp-object-azure
 */

defined( 'ABSPATH' ) || exit;

define( 'WP_OBJECT_AZURE_VERSION', '2.0.0' );
define( 'WP_OBJECT_AZURE_FILE', __FILE__ );
define( 'WP_OBJECT_AZURE_DIR', __DIR__ );

$wp_object_azure_autoload = is_readable( __DIR__ . '/vendor-prefixed/autoload.php' ) ? __DIR__ . '/vendor-prefixed/autoload.php' : __DIR__ . '/vendor/autoload.php';
if ( is_readable( $wp_object_azure_autoload ) ) {
	require $wp_object_azure_autoload;
	if ( str_contains( $wp_object_azure_autoload, 'vendor-prefixed' ) ) {
		foreach ( array( 'Config.php', 'Manifest.php', 'Lifecycle.php', 'ObjectState.php', 'LocalRestore.php', 'DeletionLedger.php', 'Storage.php', 'Admin.php', 'Cli.php', 'Plugin.php' ) as $wp_object_azure_class ) {
			require_once __DIR__ . '/src/' . $wp_object_azure_class;
		}
	}
	\WpObjectAzure\Plugin::boot();
} else {
	add_action(
		'admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'WP Object Storage for Azure is missing its Composer dependencies. Install a release ZIP or run composer install.', 'wp-object-azure' ) . '</p></div>';
			}
		}
	);
}
