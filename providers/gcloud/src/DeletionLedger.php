<?php

declare(strict_types=1);

namespace Ashutosh\WPObject\GCloud;

use Throwable;

final class DeletionLedger {

	private const OPTION = 'wp_object_remote_delete_failures';

	public static function record( string $provider, string $key ): void {
		if ( '' === $key ) {
			return;
		}
		$entries = self::entries();
		$id      = self::id( $provider, $key );
		$entries[ $id ] = array(
			'provider'   => $provider,
			'site_id'    => self::siteId(),
			'key'        => $key,
			'attempts'   => (int) ( $entries[ $id ]['attempts'] ?? 0 ) + 1,
			'updated_at' => gmdate( 'c' ),
		);
		self::save( $entries );
	}

	public static function forget( string $provider, string $key ): void {
		$entries = self::entries();
		unset( $entries[ self::id( $provider, $key ) ] );
		self::save( $entries );
	}

	/** @param callable(string):void $delete
	 * @param list<string> $activeKeys
	 * @return array{retried:int,remaining:int}
	 */
	public static function retry( string $provider, callable $delete, array $activeKeys = array() ): array {
		$entries = self::entries();
		$retried = 0;
		foreach ( $entries as $id => $entry ) {
			if ( ( $entry['provider'] ?? '' ) !== $provider || (int) ( $entry['site_id'] ?? 0 ) !== self::siteId() || empty( $entry['key'] ) ) {
				continue;
			}
			if ( in_array( (string) $entry['key'], $activeKeys, true ) ) {
				continue;
			}
			++$retried;
			try {
				$delete( (string) $entry['key'] );
				unset( $entries[ $id ] );
			} catch ( Throwable ) {
				$entries[ $id ]['attempts']   = (int) ( $entry['attempts'] ?? 0 ) + 1;
				$entries[ $id ]['updated_at'] = gmdate( 'c' );
			}
		}
		self::save( $entries );
		$remaining = count(
			array_filter(
				$entries,
				static fn ( array $entry ): bool => ( $entry['provider'] ?? '' ) === $provider && (int) ( $entry['site_id'] ?? 0 ) === self::siteId()
			)
		);
		return array(
			'retried' => $retried,
			'remaining' => $remaining,
		);
	}

	/** @return array<string,array<string,mixed>> */
	private static function entries(): array {
		$value = get_site_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/** @param array<string,array<string,mixed>> $entries */
	private static function save( array $entries ): void {
		update_site_option( self::OPTION, $entries );
	}

	private static function id( string $provider, string $key ): string {
		return hash( 'sha256', $provider . "\0" . self::siteId() . "\0" . $key );
	}

	private static function siteId(): int {
		return max( 1, (int) get_current_blog_id() );
	}
}
