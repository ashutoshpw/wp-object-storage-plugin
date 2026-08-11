<?php
define( 'DAY_IN_SECONDS', 86400 );
function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
	return $value; }
function sanitize_text_field( string $value ): string {
	return $value; }
function esc_url_raw( string $value, array $protocols = array() ): string {
	return $value; }
function absint( mixed $value ): int {
	return abs( (int) $value ); }
class WP_CLI {
	public static function add_command( string $name, object $command ): void {}
	public static function log( string $message ): void {}
	public static function warning( string $message ): void {}
	public static function error( string $message ): never {
		throw new RuntimeException( $message ); }
	public static function success( string $message ): void {}
}
require_once dirname( __DIR__ ) . '/vendor/autoload.php';
