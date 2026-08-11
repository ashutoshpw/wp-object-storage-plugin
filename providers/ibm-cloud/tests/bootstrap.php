<?php
require_once dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'WP_OBJECT_ACTIVE_PROVIDER' ) ) {
	define( 'WP_OBJECT_ACTIVE_PROVIDER', 'ibm-cloud' );
}

$GLOBALS['wp_test_meta']         = array();
$GLOBALS['wp_test_metadata']     = array();
$GLOBALS['wp_test_intermediate'] = array();
$GLOBALS['wp_test_deleted']      = array();
$GLOBALS['wp_test_actions']      = array();
$GLOBALS['wp_test_attached']     = array();
$GLOBALS['wp_test_options']      = array();
$GLOBALS['wp_test_site_options'] = array();
$GLOBALS['wp_test_blog_id']      = 1;
$GLOBALS['wp_test_post_ids']     = array();

if ( ! defined( 'DOING_AJAX' ) ) {
	define( 'DOING_AJAX', true );
}

function add_filter() {}
function add_action() {}
function register_activation_hook() {}
function get_option( $name, $default = false ) { return $GLOBALS['wp_test_options'][ $name ] ?? $default; }
function get_site_option( $name, $default = false ) { return $GLOBALS['wp_test_site_options'][ $name ] ?? $default; }
function update_site_option( $name, $value ) { $GLOBALS['wp_test_site_options'][ $name ] = $value; return true; }
function get_current_blog_id() { return $GLOBALS['wp_test_blog_id']; }
function get_posts( $args ) { return $GLOBALS['wp_test_post_ids']; }
function get_post_meta( $id, $key ) { return $GLOBALS['wp_test_meta'][ $id ][ $key ] ?? ''; }
function get_attached_file( $id ) { return $GLOBALS['wp_test_attached'][ $id ] ?? false; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['wp_test_meta'][ $id ][ $key ] = $value; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['wp_test_meta'][ $id ][ $key ] ); }
function wp_get_attachment_metadata( $id ) { return $GLOBALS['wp_test_metadata'][ $id ] ?? false; }
function image_get_intermediate_size( $id, $size ) { return $GLOBALS['wp_test_intermediate'][ $id ][ is_array( $size ) ? implode( 'x', $size ) : $size ] ?? false; }
function wp_get_upload_dir() { return array( 'basedir' => '/tmp/uploads', 'baseurl' => 'https://local.example/uploads' ); }
function trailingslashit( $value ) { return rtrim( $value, '/' ) . '/'; }
function wp_basename( $value ) { return basename( $value ); }
function apply_filters( $hook, $value ) { return $value; }
function do_action( ...$args ) { $GLOBALS['wp_test_actions'][] = $args; }
function wp_delete_file( $path ) { $GLOBALS['wp_test_deleted'][] = $path; if ( is_file( $path ) ) { unlink( $path ); } }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function current_user_can( $capability ) { return 'upload_files' === $capability; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', $value ) ?? '' ); }
function wp_unslash( $value ) { return $value; }
function wp_mkdir_p( $path ) { return is_dir( $path ) || mkdir( $path, 0777, true ); }
function wp_check_filetype( $path ) { return array( 'type' => 'image/jpeg' ); }
function is_multisite() { return false; }
function wp_doing_ajax() { return true; }
function absint( $value ) { return abs( (int) $value ); }

require_once dirname( __DIR__ ) . '/src/Provider.php';
require_once dirname( __DIR__ ) . '/src/DeletionLedger.php';
require_once dirname( __DIR__ ) . '/src/Plugin.php';
