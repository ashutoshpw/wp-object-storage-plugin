<?php
/**
 * Plugin Name: WP Object - DreamObjects
 * Description: Offload WordPress media to DreamObjects with safe local fallback.
 * Version: 1.0.0
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * Author: Ashutosh
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI: https://github.com/ashutoshpw/wp-object-dreamhost
 * Text Domain: wp-object-dreamhost
 */

defined( 'ABSPATH' ) || exit;

$wp_object_dreamhost_autoloaders = array(
	__DIR__ . '/vendor-prefixed/autoload.php',
	__DIR__ . '/vendor/autoload.php',
);
foreach ( $wp_object_dreamhost_autoloaders as $wp_object_dreamhost_autoloader ) {
	if ( is_readable( $wp_object_dreamhost_autoloader ) ) {
		require_once $wp_object_dreamhost_autoloader;
		break;
	}
}

require_once __DIR__ . '/src/Provider.php';
require_once __DIR__ . '/src/DeletionLedger.php';
require_once __DIR__ . '/src/Plugin.php';
require_once __DIR__ . '/src/Cli.php';

register_activation_hook( __FILE__, array( 'WpObjectDreamhost\\Plugin', 'activate' ) );
add_action( 'plugins_loaded', array( 'WpObjectDreamhost\\Plugin', 'boot' ) );
