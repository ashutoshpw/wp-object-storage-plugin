<?php
declare(strict_types=1);
final class WP_CLI {

	public static function add_command( string $name, object $command ): void {}
	public static function log( string $message ): void {}
	public static function success( string $message ): void {}
	public static function warning( string $message ): void {}
	public static function error( string $message ): never {
		throw new RuntimeException( $message ); }
}
