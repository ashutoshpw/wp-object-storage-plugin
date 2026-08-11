<?php

namespace WpObjectAzure;

use Throwable;

final class DeletionLedger {
	private const OPTION = 'wp_object_azure_deletion_ledger';

	public function record( string $key ): void {
		$state = self::record_state( $this->state(), 'azure', get_current_blog_id(), $key );
		update_option( self::OPTION, $state, false );
	}

	public function remove( string $key ): void {
		$state = $this->state();
		unset( $state[ self::id( 'azure', get_current_blog_id(), $key ) ] );
		$this->save( $state );
	}

	/** @param list<string> $active_keys
	 *  @param callable(string): void $delete
	 */
	public function retry( array $active_keys, callable $delete ): int {
		$before = $this->state();
		$after  = self::retry_state( $before, 'azure', get_current_blog_id(), $active_keys, $delete );
		$this->save( $after );
		return count( $before ) - count( $after );
	}

	/** @param list<array<string, mixed>> $manifests
	 *  @param list<string> $inflight
	 *  @return list<string>
	 */
	public static function active_keys( array $manifests, string $provider, array $inflight = array() ): array {
		$keys = $inflight;
		foreach ( $manifests as $manifest ) {
			if ( ( $manifest['provider'] ?? null ) !== $provider ) {
				continue;
			}
			foreach ( (array) ( $manifest['objects'] ?? array() ) as $entry ) {
				if ( is_array( $entry ) && ! empty( $entry['key'] ) ) {
					$keys[] = (string) $entry['key'];
				}
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/** @param array<string, array<string, mixed>> $state
	 *  @return array<string, array<string, mixed>>
	 */
	public static function record_state( array $state, string $provider, int $site_id, string $key ): array {
		if ( '' === $key ) {
			return $state;
		}
		$id           = self::id( $provider, $site_id, $key );
		$state[ $id ] = array(
			'provider'   => $provider,
			'site_id'    => $site_id,
			'key'        => $key,
			'status'     => 'cleanup_failed',
			'attempts'   => (int) ( $state[ $id ]['attempts'] ?? 0 ),
			'updated_at' => gmdate( 'c' ),
		);
		return $state;
	}

	/** @param array<string, array<string, mixed>> $state
	 *  @param list<string> $active_keys
	 *  @param callable(string): void $delete
	 *  @return array<string, array<string, mixed>>
	 */
	public static function retry_state( array $state, string $provider, int $site_id, array $active_keys, callable $delete ): array {
		foreach ( $state as $id => $entry ) {
			$key = (string) ( $entry['key'] ?? '' );
			if ( ( $entry['provider'] ?? null ) !== $provider || ( $entry['site_id'] ?? null ) !== $site_id || '' === $key || in_array( $key, $active_keys, true ) ) {
				continue;
			}
			try {
				$delete( $key );
				unset( $state[ $id ] );
			} catch ( Throwable $error ) {
				$state[ $id ]['attempts']   = (int) ( $entry['attempts'] ?? 0 ) + 1;
				$state[ $id ]['updated_at'] = gmdate( 'c' );
			}
		}
		return $state;
	}

	/** @return array<string, array<string, mixed>> */
	private function state(): array {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/** @param array<string, array<string, mixed>> $state */
	private function save( array $state ): void {
		if ( $state ) {
			update_option( self::OPTION, $state, false );
		} else {
			delete_option( self::OPTION );
		}
	}

	private static function id( string $provider, int $site_id, string $key ): string {
		return hash( 'sha256', $provider . '|' . $site_id . '|' . $key );
	}
}
