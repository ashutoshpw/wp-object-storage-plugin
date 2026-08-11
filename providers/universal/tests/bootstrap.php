<?php
declare(strict_types=1);
require dirname( __DIR__ ) . '/vendor/autoload.php';
require __DIR__ . '/wp-cli-stubs.php';
$GLOBALS['wp_test_options']      = array();
$GLOBALS['wp_test_site_options'] = array();
$GLOBALS['wp_test_meta']         = array();
$GLOBALS['wp_test_attached']     = array();
$GLOBALS['wp_test_blog_id']      = 1;
$GLOBALS['wp_test_post_ids']     = array();
if ( ! defined( 'DOING_AJAX' ) ) {
	define( 'DOING_AJAX', true );
}
function get_option( string $name, mixed $default = false ): mixed {
	return $GLOBALS['wp_test_options'][ $name ] ?? $default; }
function get_site_option( string $name, mixed $default = false ): mixed {
	return $GLOBALS['wp_test_site_options'][ $name ] ?? $default; }
function update_site_option( string $name, mixed $value ): bool {
	$GLOBALS['wp_test_site_options'][ $name ] = $value;
	return true; }
function get_current_blog_id(): int {
	return $GLOBALS['wp_test_blog_id']; }
function get_posts( array $args ): array {
	return $GLOBALS['wp_test_post_ids']; }
function get_post_meta( int $id, string $key, bool $single = false ): mixed {
	return $GLOBALS['wp_test_meta'][ $id ][ $key ] ?? ''; }
function get_attached_file( int $id ): mixed {
	return $GLOBALS['wp_test_attached'][ $id ] ?? false; }
function update_post_meta( int $id, string $key, mixed $value ): void {
	$GLOBALS['wp_test_meta'][ $id ][ $key ] = $value; }
function delete_post_meta( int $id, string $key ): void {
	unset( $GLOBALS['wp_test_meta'][ $id ][ $key ] ); }
function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
	return $value; }
function untrailingslashit( string $value ): string {
	return rtrim( $value, '/\\' ); }
function trailingslashit( string $value ): string {
	return rtrim( $value, '/\\' ) . '/'; }
function wp_normalize_path( string $path ): string {
	return str_replace( '\\', '/', $path ); }
function wp_get_upload_dir(): array {
	return array(
		'basedir' => '/tmp/uploads',
		'baseurl' => 'https://example.test/uploads',
	); }
function current_user_can( string $capability ): bool {
	return 'upload_files' === $capability; }
function sanitize_key( string $value ): string {
	return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', $value ) ?? '' ); }
function wp_unslash( string $value ): string {
	return $value; }
function wp_mkdir_p( string $path ): bool {
	return is_dir( $path ) || mkdir( $path, 0777, true ); }
function wp_delete_file( string $path ): void {
	if ( is_file( $path ) ) {
		unlink( $path ); } }
function do_action( string $hook, mixed ...$args ): void {}
function wp_check_filetype( string $path ): array {
	return array( 'type' => 'image/jpeg' ); }
function is_multisite(): bool {
	return false; }
function wp_doing_ajax(): bool {
	return true; }
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( string $url ): array|false {
		return parse_url( $url ); } }
