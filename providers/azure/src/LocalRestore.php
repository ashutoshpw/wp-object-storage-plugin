<?php

namespace WpObjectAzure;

use Throwable;

final class LocalRestore {
	/** @param mixed $manifest
	 *  @return array<string, array<string, mixed>>|null
	 */
	public static function complete_objects( mixed $manifest, string $provider ): ?array {
		return Manifest::complete( $manifest, $provider ) ? $manifest['objects'] : null;
	}

	/** @param mixed $manifest
	 *  @return array<string, mixed>|null
	 */
	public static function object( mixed $manifest, string $provider, string $relative, bool $explicitly_cleaned ): ?array {
		return $explicitly_cleaned ? Manifest::object( $manifest, $relative, $provider ) : null;
	}

	/** @param array<string, mixed> $entry */
	public static function valid_file( string $path, array $entry ): bool {
		return is_file( $path )
			&& (int) filesize( $path ) === $entry['size']
			&& hash_equals( $entry['sha256'], (string) hash_file( 'sha256', $path ) );
	}

	/** @param array<string, mixed> $entry
	 *  @param callable(string): void $download
	 */
	public static function download_atomic( string $path, array $entry, callable $download ): bool {
		$temporary = '';
		try {
			$temporary = $path . '.wp-object-' . bin2hex( random_bytes( 8 ) ) . '.tmp';
			$download( $temporary );
			return self::valid_file( $temporary, $entry ) && rename( $temporary, $path );
		} catch ( Throwable $error ) {
			return false;
		} finally {
			if ( '' !== $temporary && is_file( $temporary ) ) {
				unlink( $temporary );
			}
		}
	}
}
