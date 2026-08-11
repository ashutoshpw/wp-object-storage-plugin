<?php
/**
 * Plugin Name: WP Object Storage for Universal S3-compatible
 * Description: Reliably offloads WordPress media to Universal S3-compatible Object Storage while retaining local fallbacks.
 * Version: 1.0.0
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * Author: Ashutosh
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI: https://github.com/ashutoshpw/wp-object-universal
 * Text Domain: wp-object-universal
 */
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
define( __NAMESPACE__ . '\\VERSION', '1.0.0' );
define( __NAMESPACE__ . '\\PLUGIN_FILE', __FILE__ );
$autoload = __DIR__ . '/vendor/autoload.php';
if ( ! is_readable( $autoload ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'WP Object Storage for Universal S3-compatible is incomplete. Install a packaged release containing Composer dependencies.', 'wp-object-universal' ) . '</p></div>';
			}
		}
	);
	return;
}
require $autoload;
foreach ( array( 'Config', 'Storage', 'DeletionLedger', 'Media', 'Delivery', 'Admin', 'Command', 'Plugin' ) as $class_file ) {
	require_once __DIR__ . '/src/' . $class_file . '.php';
}
Plugin::boot();
