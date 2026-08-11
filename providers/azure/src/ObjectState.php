<?php

namespace WpObjectAzure;

use Throwable;

final class ObjectState {
	/** @param mixed $manifest */
	public static function owned_manifest( mixed $manifest, string $provider ): bool {
		return is_array( $manifest ) && ( $manifest['provider'] ?? null ) === $provider;
	}

	public static function default_key( string $prefix, string $relative, int $attachment_id, string $site_prefix = '' ): string {
		$parts = array_filter( array( trim( $site_prefix, '/' ), trim( $prefix, '/' ), 'attachments', (string) $attachment_id, ltrim( $relative, '/' ) ), static fn ( string $part ): bool => '' !== $part );
		return implode( '/', $parts );
	}

	/** @param array<string, array<string, mixed>> $old
	 *  @param list<string> $desired
	 *  @param list<string> $uploadable
	 *  @return array<string, array<string, mixed>>
	 */
	public static function preserve_missing_desired( array $old, array $desired, array $uploadable ): array {
		$preserved = array();
		foreach ( $desired as $relative ) {
			$entry = $old[ $relative ] ?? null;
			if ( in_array( $relative, $uploadable, true ) || ! is_array( $entry ) || 'uploaded' !== ( $entry['status'] ?? null ) || empty( $entry['key'] ) ) {
				continue;
			}
			$preserved[ $relative ] = $entry;
		}
		return $preserved;
	}

	/** @param array<string, array<string, mixed>> $old
	 *  @param array<string, array<string, mixed>> $current
	 *  @param list<array<string, mixed>> $stale
	 *  @return list<array<string, mixed>>
	 */
	public static function stale_after_success( array $old, array $current, array $stale ): array {
		foreach ( $old as $relative => $object ) {
			if ( ! isset( $current[ $relative ] ) || ( $object['key'] ?? null ) !== ( $current[ $relative ]['key'] ?? null ) ) {
				$stale[] = $object;
			}
		}
		return self::unique( $stale, self::keys( $current ) );
	}

	/** @param array<string, array<string, mixed>> $old
	 *  @param array<string, array<string, mixed>> $uploaded
	 *  @param list<array<string, mixed>> $stale
	 *  @return array{objects:array<string,array<string,mixed>>,stale_objects:list<array<string,mixed>>}
	 */
	public static function preserve_failure( array $old, array $uploaded, array $stale, string $failed_key ): array {
		foreach ( $uploaded as $relative => $entry ) {
			$previous = $old[ $relative ] ?? null;
			if ( is_array( $previous ) && ! empty( $previous['key'] ) && (string) ( $entry['key'] ?? '' ) !== (string) $previous['key'] ) {
				$stale[] = $previous;
			}
		}
		$objects = array_replace( $old, $uploaded );
		if ( '' !== $failed_key ) {
			$stale[] = array(
				'key'    => $failed_key,
				'status' => 'cleanup_pending',
			);
		}
		return array(
			'objects'       => $objects,
			'stale_objects' => self::unique( $stale, self::keys( $objects ) ),
		);
	}

	/** @param list<array<string, mixed>> $objects
	 *  @param list<string> $active_keys
	 *  @param callable(string): void $delete
	 *  @param callable(string): void|null $deleted
	 *  @param callable(string,Throwable): void|null $failed
	 *  @return list<array<string, mixed>>
	 */
	public static function cleanup( array $objects, array $active_keys, callable $delete, ?callable $deleted = null, ?callable $failed = null ): array {
		$remaining = array();
		foreach ( self::unique( $objects, $active_keys ) as $object ) {
			$key = (string) $object['key'];
			try {
				$delete( $key );
				if ( null !== $deleted ) {
					$deleted( $key );
				}
			} catch ( Throwable $error ) {
				$object['status'] = 'cleanup_failed';
				$object['error']  = 'remote_delete_failed';
				$remaining[]      = $object;
				if ( null !== $failed ) {
					$failed( $key, $error );
				}
			}
		}
		return $remaining;
	}

	/** @param array<string, array<string, mixed>> $objects
	 *  @return list<string>
	 */
	private static function keys( array $objects ): array {
		return array_values( array_filter( array_map( static fn ( array $entry ): string => (string) ( $entry['key'] ?? '' ), $objects ) ) );
	}

	/** @param list<array<string, mixed>> $objects
	 *  @param list<string> $excluded
	 *  @return list<array<string, mixed>>
	 */
	private static function unique( array $objects, array $excluded ): array {
		$result = array();
		$seen   = array_fill_keys( $excluded, true );
		foreach ( $objects as $object ) {
			$key = (string) ( $object['key'] ?? '' );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$result[]     = $object;
		}
		return $result;
	}
}
